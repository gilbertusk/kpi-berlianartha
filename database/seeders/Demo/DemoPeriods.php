<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\ActualEvidence\Application\ActualAccess;
use App\Modules\ActualEvidence\Application\ActualEntry;
use App\Modules\ActualEvidence\Application\ActualService;
use App\Modules\ActualEvidence\Application\EvidenceService;
use App\Modules\ActualEvidence\Infrastructure\Persistence\Models\KpiActual;
use App\Modules\IdentityAccess\Application\UnitScope;
use App\Modules\PeriodAssignment\Application\PeriodService;
use App\Modules\PeriodAssignment\Application\PeriodSetup;
use App\Modules\PeriodAssignment\Domain\ApprovalStage;
use App\Modules\PeriodAssignment\Domain\PeriodStatus;
use App\Modules\PeriodAssignment\Infrastructure\Persistence\Models\AssessmentPeriod;
use App\Modules\PeriodAssignment\Infrastructure\Persistence\Models\PeriodAssignment;
use App\Modules\Scoring\Application\ScoreAccess;
use App\Modules\Scoring\Application\ScoringService;
use App\Modules\Shared\Application\Audit\Actor;
use App\Modules\Shared\Domain\Exceptions\BusinessRuleViolation;
use App\Modules\Target\Application\TargetEntry;
use App\Modules\Target\Application\TargetService;
use App\Modules\Target\Infrastructure\Persistence\Models\PeriodTarget;
use App\Modules\Workflow\Application\CorrectionService;
use App\Modules\Workflow\Application\WorkflowService;
use App\Modules\Workflow\Infrastructure\Persistence\Models\ScorecardReview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Four monthly DEMO periods that show every stage of the assessment cycle:
 *
 *   -3 months  LOCKED       all approved; one correction approved after lock
 *   -2 months  REVIEW       reviews at every stage, one returned
 *   -1 month   IN_PROGRESS  actuals mixed: verified, submitted, draft, rejected, missing
 *    0        OPEN         targets being set (drafts, submitted, approved)
 *
 * Periods run through the same services as the UI, so every rule, audit
 * record, and outbox event applies.
 */
final class DemoPeriods
{
    public const PREFIX = 'DEMO-';

    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function __construct(
        private DemoContext $context,
        private PeriodService $periods,
        private TargetService $targets,
        private ActualService $actuals,
        private EvidenceService $evidence,
        private ScoringService $scoring,
        private WorkflowService $workflow,
        private CorrectionService $corrections,
    ) {}

    public function seed(): void
    {
        $this->locked($this->context->monthStart(-3));
        $this->inReview($this->context->monthStart(-2));
        $this->inProgress($this->context->monthStart(-1));
        $this->open($this->context->monthStart(0));
    }

    public static function code(CarbonImmutable $start): string
    {
        return self::PREFIX.$start->format('Y-m');
    }

    private function locked(CarbonImmutable $start): void
    {
        $period = $this->create($start);

        if ($period === null) {
            return;
        }

        $this->approveAllTargets($period);
        $period = $this->periods->startProgress($this->hrActor(), $period->id, $period->fresh()->lock_version);
        $this->enterActuals($period, 0);
        $this->submitAndVerifyAll($period);
        $this->calculate($period, 'Perhitungan bulanan [DEMO]');
        $period = $this->periods->advance($this->hrActor(), $period->id, $period->fresh()->lock_version, PeriodStatus::Review);

        foreach ($this->reviews($period) as $review) {
            $this->approveToFinal($review, $review->id % 7 === 0 ? 'calibrate' : 'confirm');
        }

        $period = $this->periods->advance($this->hrActor(), $period->id, $period->fresh()->lock_version, PeriodStatus::Finalized);
        $period = $this->periods->advance($this->hrActor(), $period->id, $period->fresh()->lock_version, PeriodStatus::Locked);

        // A correction after lock: HR requests, Management (another person) approves.
        $actual = $this->firstActual($period, 'PROD-WOVEN', 'DEMO-PROD-WOVEN-YIELD');

        if ($actual !== null) {
            $hr = $this->context->user('dev.hr');
            $request = $this->corrections->request($this->context->actor($hr), $hr, $actual->id, '93.5', null, '[DEMO] Salah input laporan produksi bulanan', 'DEMO-MEMO-001');
            $management = $this->context->user('dev.management');
            $this->corrections->approve($this->context->actor($management), $management, $request->id, $request->fresh()->lock_version, '[DEMO] Disetujui sesuai bukti');
        }

        $this->context->info("[DEMO] Periode {$period->code}: Locked, termasuk 1 koreksi disetujui.");
    }

    private function inReview(CarbonImmutable $start): void
    {
        $period = $this->create($start);

        if ($period === null) {
            return;
        }

        $this->approveAllTargets($period);
        $period = $this->periods->startProgress($this->hrActor(), $period->id, $period->fresh()->lock_version);
        $this->enterActuals($period, 1);
        $this->submitAndVerifyAll($period);
        $this->calculate($period, 'Perhitungan bulanan [DEMO]');
        $period = $this->periods->advance($this->hrActor(), $period->id, $period->fresh()->lock_version, PeriodStatus::Review);

        // Spread reviews over every stage so each approver has work waiting.
        foreach ($this->reviews($period)->values() as $index => $review) {
            match ($index % 5) {
                0 => null,                                              // waiting for manager review
                1 => $this->approveStage($review, ApprovalStage::Review),   // waiting for calibration
                2 => $this->approveToCalibrated($review),               // waiting for final approval
                3 => $this->approveToFinal($review, 'confirm'),         // final approved
                default => $this->returnForRevision($review),          // returned to HR
            };
        }

        // HR requests a correction that Management still has to decide.
        $actual = $this->firstActual($period, 'ACC-AR', 'DEMO-ACC-AR-COLLECTION');

        if ($actual !== null) {
            $hr = $this->context->user('dev.hr');
            $this->corrections->request($this->context->actor($hr), $hr, $actual->id, '88', null, '[DEMO] Data penagihan diperbarui dari aging report', 'DEMO-MEMO-002');
        }

        $this->context->info("[DEMO] Periode {$period->code}: Review, approval tersebar di semua tahap.");
    }

    private function inProgress(CarbonImmutable $start): void
    {
        $period = $this->create($start, [
            'actual_submission' => $this->context->daysFromToday(5),
            'verification' => $this->context->daysFromToday(8),
            'review' => $this->context->daysFromToday(12),
            'calibration' => $this->context->daysFromToday(15),
            'final_approval' => $this->context->daysFromToday(18),
        ]);

        if ($period === null) {
            return;
        }

        $this->approveAllTargets($period);
        $period = $this->periods->startProgress($this->hrActor(), $period->id, $period->fresh()->lock_version);

        // Mixed states: about 55% verified, 15% submitted, 10% rejected, 10% draft, 10% missing.
        $targets = $this->targetsOf($period);
        $entered = $targets->filter(fn (PeriodTarget $target, int $index): bool => $index % 10 !== 9)->values();
        $this->saveActuals($period, $entered, 2);
        $this->attachSampleEvidence($period);

        $hr = $this->hrActor();
        $toSubmit = $entered->filter(fn (PeriodTarget $target, int $index): bool => $index % 10 !== 8)->values();
        $this->actuals->submit($hr, $period->id, ActualAccess::everything(), $this->actualIds($toSubmit));

        $toVerify = $toSubmit->filter(fn (PeriodTarget $target, int $index): bool => $index % 10 < 6)->values();
        $this->actuals->verify($this->context->actor($this->context->user('dev.management')), $period->id, ActualAccess::everything(), $this->actualIds($toVerify));

        $toReject = $toSubmit->filter(fn (PeriodTarget $target, int $index): bool => $index % 10 === 7)->values();

        foreach ($this->actualIds($toReject) as $actualId) {
            $version = KpiActual::query()->findOrFail($actualId)->versions()->orderByDesc('version_number')->firstOrFail();
            $this->actuals->reject($this->context->actor($this->context->user('dev.management')), $version->id, $version->lock_version, ActualAccess::everything(), '[DEMO] Angka tidak cocok dengan laporan sumber');
        }

        $this->calculate($period, 'Perhitungan sementara [DEMO]');
        $this->context->info("[DEMO] Periode {$period->code}: In progress, aktual campuran.");
    }

    private function open(CarbonImmutable $start): void
    {
        $period = $this->create($start, [
            'target_setting' => $this->context->daysFromToday(7),
            'actual_submission' => $start->endOfMonth()->addDays(5)->format('Y-m-d'),
        ]);

        if ($period === null) {
            return;
        }

        // Targets in mixed states: approved, submitted, and drafts.
        $targets = $this->targetsOf($period);
        $this->targets->saveDrafts($this->hrActor(), $period->id, $this->allUnits(), $this->targetEntries($targets));
        $submitted = array_values(array_map(intval(...), $targets->filter(fn (PeriodTarget $target, int $index): bool => $index % 3 !== 2)->pluck('id')->all()));
        $this->targets->submit($this->hrActor(), $period->id, $this->allUnits(), $submitted);
        $approved = array_values(array_map(intval(...), $targets->filter(fn (PeriodTarget $target, int $index): bool => $index % 3 === 0)->pluck('id')->all()));
        $this->targets->approve($this->context->actor($this->context->user('dev.management')), $period->id, $this->allUnits(), $approved);

        $this->context->info("[DEMO] Periode {$period->code}: Open, target sebagian disetujui.");
    }

    /**
     * @param  array<string, string>  $deadlines
     */
    private function create(CarbonImmutable $start, array $deadlines = []): ?AssessmentPeriod
    {
        $code = self::code($start);

        if (AssessmentPeriod::query()->where('code', $code)->exists()) {
            return null;
        }

        $name = '[DEMO] '.self::MONTHS[$start->month - 1].' '.$start->year;
        $period = $this->periods->createDraft($this->hrActor(), new PeriodSetup(
            code: $code,
            name: $name,
            type: 'monthly',
            startsOn: $start->format('Y-m-d'),
            endsOn: $start->endOfMonth()->format('Y-m-d'),
            unitId: $this->context->unitId('BAL'),
            referenceDate: $start->format('Y-m-d'),
            notes: 'Data sintetis untuk preview lokal; bukan data bisnis resmi.',
            deadlines: $deadlines,
        ));

        return $this->periods->open($this->hrActor(), $period->id, $period->lock_version);
    }

    private function approveAllTargets(AssessmentPeriod $period): void
    {
        $this->targets->saveDrafts($this->hrActor(), $period->id, $this->allUnits(), $this->targetEntries($this->targetsOf($period)));
        $this->targets->submit($this->hrActor(), $period->id, $this->allUnits());
        $this->targets->approve($this->context->actor($this->context->user('dev.management')), $period->id, $this->allUnits());
    }

    private function enterActuals(AssessmentPeriod $period, int $monthSeed): void
    {
        $this->saveActuals($period, $this->targetsOf($period), $monthSeed);
    }

    /**
     * @param  Collection<int, PeriodTarget>  $targets
     */
    private function saveActuals(AssessmentPeriod $period, Collection $targets, int $monthSeed): void
    {
        $catalog = $this->catalogByCode();
        $entries = [];

        foreach ($targets->values() as $index => $target) {
            [$direction, $valueType, $value] = $catalog[$target->kpi_code] ?? ['higher_is_better', 'percentage', '100'];
            $entries[] = new ActualEntry(
                reference: $target->public_id,
                targetId: $target->id,
                windowStart: $period->starts_on,
                windowEnd: $period->ends_on,
                value: DemoKpiCatalog::actual($value, $direction, $valueType, $index + $monthSeed * 11 + $target->id),
                unit: (string) $target->definitionVersion->unit,
                note: '[DEMO] Aktual sintetis',
                sourceSystem: DemoContext::SOURCE,
                sourceReference: $period->code.'-'.$target->public_id,
            );
        }

        foreach (array_chunk($entries, 200) as $chunk) {
            $this->actuals->saveDrafts($this->hrActor(), $period->id, ActualAccess::everything(), $chunk, '[DEMO] Data historis dimuat sekaligus');
        }
    }

    private function submitAndVerifyAll(AssessmentPeriod $period): void
    {
        $this->actuals->submit($this->hrActor(), $period->id, ActualAccess::everything(), null, '[DEMO] Data historis dimuat sekaligus');
        $this->actuals->verify($this->context->actor($this->context->user('dev.management')), $period->id, ActualAccess::everything());
    }

    private function calculate(AssessmentPeriod $period, string $reason): void
    {
        $this->scoring->calculate($this->hrActor(), $period->id, ScoreAccess::everything(), $reason);
    }

    private function attachSampleEvidence(AssessmentPeriod $period): void
    {
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

        $actuals = KpiActual::query()
            ->whereHas('target', fn ($query) => $query->where('assessment_period_id', $period->id))
            ->orderBy('id')
            ->limit(4)
            ->get();

        foreach ($actuals as $actual) {
            try {
                $this->evidence->attach($this->hrActor(), $actual->id, 'laporan-demo.pdf', $pdf);
            } catch (BusinessRuleViolation) {
                // Object storage or scanner unavailable locally: evidence is optional in the demo.
                return;
            }
        }
    }

    private function approveStage(ScorecardReview $review, ApprovalStage $stage): void
    {
        $approver = $this->approverFor($review, $stage);

        if ($approver !== null) {
            $this->workflow->approve($this->context->actor($approver), $approver, $review->id, $review->fresh()->lock_version, '[DEMO] Sesuai');
        }
    }

    private function approveToCalibrated(ScorecardReview $review): void
    {
        $this->approveStage($review, ApprovalStage::Review);
        $hr = $this->approverFor($review, ApprovalStage::Calibration);

        if ($hr !== null && $review->fresh()->pendingStage() === ApprovalStage::Calibration) {
            $this->workflow->calibrate($this->context->actor($hr), $hr, $review->id, $review->fresh()->lock_version, null, null);
        }
    }

    private function approveToFinal(ScorecardReview $review, string $calibration): void
    {
        $this->approveStage($review, ApprovalStage::Review);
        $fresh = $review->fresh();
        $hr = $this->approverFor($fresh, ApprovalStage::Calibration);

        if ($hr !== null && $fresh->pendingStage() === ApprovalStage::Calibration) {
            $score = $calibration === 'calibrate' ? $this->calibratedScore($fresh) : null;
            $this->workflow->calibrate($this->context->actor($hr), $hr, $review->id, $fresh->lock_version, $score, $score === null ? null : '[DEMO] Hasil forum kalibrasi', $score === null ? null : 'DEMO-NOTULEN-KALIBRASI');
        }

        $this->approveStage($review->fresh(), ApprovalStage::FinalApproval);
    }

    private function returnForRevision(ScorecardReview $review): void
    {
        $approver = $this->approverFor($review, ApprovalStage::Review);

        if ($approver !== null) {
            $this->workflow->returnForRevision($this->context->actor($approver), $approver, $review->id, $review->fresh()->lock_version, '[DEMO] Mohon cek ulang aktual output');
        }
    }

    /**
     * The first planned approver of a stage that may act on this scorecard.
     */
    private function approverFor(ScorecardReview $review, ApprovalStage $stage): ?User
    {
        $assignment = PeriodAssignment::query()->with(['employee', 'approvers'])->findOrFail($review->period_assignment_id);
        $subjectUserId = $assignment->employee?->user_id;

        foreach ($assignment->approvers as $planned) {
            if ($planned->stage === $stage && $planned->user_id !== $subjectUserId) {
                return User::query()->find($planned->user_id);
            }
        }

        return null;
    }

    private function calibratedScore(ScorecardReview $review): ?string
    {
        $score = $review->calculation->final_score;

        if ($score === null) {
            return null;
        }

        $adjusted = round((float) $score + 2.5, 2);

        return number_format($adjusted, 2, '.', '');
    }

    /**
     * @return Collection<int, ScorecardReview>
     */
    private function reviews(AssessmentPeriod $period): Collection
    {
        return ScorecardReview::query()
            ->whereHas('assignment', fn ($query) => $query->where('assessment_period_id', $period->id))
            ->with('calculation')
            ->orderBy('id')
            ->get();
    }

    private function firstActual(AssessmentPeriod $period, string $unitCode, string $kpiCode): ?KpiActual
    {
        return KpiActual::query()
            ->whereHas('target', fn ($query) => $query->where('assessment_period_id', $period->id)->where('unit_code', $unitCode)->where('kpi_code', $kpiCode))
            ->orderBy('id')
            ->first();
    }

    /**
     * @return Collection<int, PeriodTarget>
     */
    private function targetsOf(AssessmentPeriod $period): Collection
    {
        return PeriodTarget::query()
            ->where('assessment_period_id', $period->id)
            ->with('definitionVersion')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, PeriodTarget>  $targets
     * @return list<TargetEntry>
     */
    private function targetEntries(Collection $targets): array
    {
        $catalog = $this->catalogByCode();

        $entries = $targets->map(fn (PeriodTarget $target): TargetEntry => new TargetEntry(
            reference: $target->public_id,
            targetId: $target->id,
            value: $catalog[$target->kpi_code][2] ?? '100',
            unit: (string) $target->definitionVersion->unit,
            sourceNote: '[DEMO] Target sintetis',
        ))->all();

        return array_values($entries);
    }

    /**
     * @param  Collection<int, PeriodTarget>  $targets
     * @return list<int>
     */
    private function actualIds(Collection $targets): array
    {
        return array_values(array_map(intval(...), KpiActual::query()->whereIn('period_target_id', $targets->pluck('id'))->pluck('id')->all()));
    }

    /**
     * KPI code => [direction, value type, demo target].
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    private function catalogByCode(): array
    {
        $map = [];

        foreach (DemoKpiCatalog::TEAMS as $teamCode => $kpis) {
            foreach ($kpis as [$suffix, , , $valueType, $direction, $target]) {
                $map["DEMO-{$teamCode}-{$suffix}"] = [$direction, $valueType, $target];
                $map["DEMO-{$teamCode}-TEAM-{$suffix}"] = [$direction, $valueType, $target];
            }
        }

        return $map;
    }

    private function allUnits(): UnitScope
    {
        return new UnitScope(true, [], false);
    }

    private function hrActor(): Actor
    {
        return $this->context->actor($this->context->user('dev.hr'));
    }
}
