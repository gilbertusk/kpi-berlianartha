<?php

use App\Modules\IdentityAccess\Http\Livewire\GuardedPage;
use App\Modules\PeriodAssignment\Domain\SubjectType;
use App\Modules\PeriodAssignment\Infrastructure\Persistence\Models\AssessmentPeriod;
use App\Modules\PeriodAssignment\Infrastructure\Persistence\Models\PeriodAssignment;
use App\Modules\Reporting\Application\ExportService;
use App\Modules\Reporting\Application\ReportCatalog;
use App\Modules\Reporting\Application\ReportFilters;
use App\Modules\Reporting\Domain\ExportStatus;
use App\Modules\Reporting\Domain\ReportFormat;
use App\Modules\Reporting\Infrastructure\Persistence\Models\ReportExport;
use App\Modules\Scoring\Application\ScoreAccess;
use App\Modules\Scoring\Application\ScorecardQuery;
use App\Modules\Scoring\Application\ScorePeriodAccess;
use App\Modules\Shared\Domain\Exceptions\SafeDomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;

/*
 * Excel export from the scorecard pages. It asks the report export queue for
 * the "scorecards" or "kpi_lines" report with the period and the filters of
 * the page (or the one subject of a scorecard page), so the file, its
 * metadata, its audit, and its access checks are those of the report page.
 * The panel is shown only when the account may run that report with those
 * filters; the export itself is authorized again by the report catalog.
 */
new class extends GuardedPage {
    /** @var array<string, string> report key => what the file holds */
    private const REPORTS = ['scorecards' => 'Ringkasan scorecard', 'kpi_lines' => 'Rincian per KPI'];

    private const LIST_LIMIT = 5;

    #[Locked]
    public string $periodId = '';

    /** Set on a scorecard page: the export holds that subject only. */
    #[Locked]
    public string $assignmentId = '';

    /** Unit filter of the period page. */
    #[Reactive]
    public ?string $unit = null;

    /** Status filter of the period page. */
    #[Reactive]
    public ?string $state = null;

    /** The filters offered() was last worked out for, and its result. */
    #[Locked]
    public string $offeredFor = '';

    /** @var array<string, string> */
    #[Locked]
    public array $offeredCache = [];

    /**
     * Names of the units the panel mentions, by code, as recorded in the
     * period's own assignment snapshot (names are effective-dated).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function unitNames(): array
    {
        $codes = collect([$this->unit ?? '', ...$this->exports->map(fn (ReportExport $export): string => (string) ($export->filters['unit'] ?? ''))->all()])
            ->filter()->unique()->values()->all();

        return $codes === [] ? [] : PeriodAssignment::query()
            ->where('assessment_period_id', $this->period->id)
            ->whereIn('unit_code', $codes)
            ->distinct()
            ->pluck('unit_name', 'unit_code')
            ->all();
    }

    public function mount(): void
    {
        $this->authorize('viewScorecards', $this->period);
    }

    #[Computed]
    public function period(): AssessmentPeriod
    {
        return AssessmentPeriod::query()->where('public_id', $this->periodId)->firstOrFail();
    }

    #[Computed]
    public function subject(): ?PeriodAssignment
    {
        if ($this->assignmentId === '') {
            return null;
        }

        return PeriodAssignment::query()->where('assessment_period_id', $this->period->id)->where('public_id', $this->assignmentId)->firstOrFail();
    }

    /**
     * The reports this account may export with the filters of the page.
     * A report that would be refused is simply not offered; the reason is
     * given by the report page, where the filters can be changed.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function offered(): array
    {
        $key = implode('|', [$this->currentUser()->id, $this->unit ?? '', $this->state ?? '']);

        if ($this->offeredFor === $key) {
            return $this->offeredCache;
        }

        $this->offeredFor = $key;

        return $this->offeredCache = $this->computeOffered();
    }

    /**
     * @return array<string, string>
     */
    private function computeOffered(): array
    {
        if (! $this->reportScopeCoversSubject()) {
            return [];
        }

        $catalog = app(ReportCatalog::class);
        $offered = [];

        foreach (self::REPORTS as $key => $label) {
            try {
                $catalog->authorize($this->currentUser(), $key, ReportFilters::fromArray($this->filtersFor($key)));
                $offered[$key] = $label;
            } catch (AuthorizationException|SafeDomainException) {
                // Not available to this account with these filters: not offered.
            }
        }

        return $offered;
    }

    /**
     * This account's latest scorecard exports of the period.
     *
     * @return Collection<int, ReportExport>
     */
    #[Computed]
    public function exports(): Collection
    {
        return ReportExport::query()
            ->where('user_id', $this->currentUser()->id)
            ->whereIn('report_key', array_keys(self::REPORTS))
            ->where('filters->period', $this->periodId)
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get();
    }

    public function export(string $report, ExportService $exports): void
    {
        abort_unless(array_key_exists($report, self::REPORTS), 404);

        if (! $this->stillAllowed()) {
            return;
        }

        try {
            $done = $this->attempt('action', __('Ekspor masuk antrean. File muncul di daftar di bawah setelah selesai.'), function () use ($exports, $report): void {
                $exports->request($this->selfActor(), $this->currentUser(), $report, ReportFormat::Xlsx->value, $this->filtersFor($report));
            });
        } catch (AuthorizationException) {
            $this->refuse();

            return;
        }

        if ($done) {
            unset($this->exports);
        }
    }

    public function retry(string $exportId, ExportService $exports): void
    {
        Gate::authorize('reports.view');
        $export = $this->own($exportId);

        $this->attempt('action', __('Ekspor dimasukkan lagi ke antrean.'), function () use ($exports, $export): void {
            $exports->retry($this->selfActor(), $this->currentUser(), $export->id);
        });

        unset($this->exports);
    }

    public function download(string $exportId, ExportService $exports): void
    {
        Gate::authorize('reports.view');
        $export = $this->own($exportId);
        $link = null;

        $done = $this->attempt('action', '', function () use ($exports, $export, &$link): void {
            $link = $exports->downloadLink($this->currentUser(), $export);
        });

        if ($done && is_string($link)) {
            $this->flash = null;
            $this->redirect($link);
        }
    }

    public function refreshExports(): void
    {
        // A poll after access was revoked stops with a message, not an error page.
        if (! Gate::allows('reports.view')) {
            $this->refuse();

            return;
        }

        unset($this->exports, $this->unitNames);
    }

    /**
     * Checks access again before an export. Access that changed after the
     * page was opened is explained on the panel instead of an error page.
     */
    private function stillAllowed(): bool
    {
        if (Gate::allows('viewScorecards', $this->period) && Gate::allows('reports.view') && $this->reportScopeCoversSubject()) {
            return true;
        }

        $this->refuse();

        return false;
    }

    private function refuse(): void
    {
        $this->flash = null;
        $this->offeredFor = '';
        $this->addError('action', __('Akses Anda ke laporan ini sudah berubah. Muat ulang halaman.'));
    }

    /**
     * Report filters for the page: its subject, or its unit and status.
     * Only the scorecard summary has a status filter.
     *
     * @return array<string, string>
     */
    private function filtersFor(string $report): array
    {
        $period = ['period' => $this->periodId];
        $subject = $this->subject;

        if ($subject !== null) {
            return $subject->subject_type === SubjectType::Employee
                ? [...$period, 'employee' => $subject->subject_code]
                : [...$period, 'unit' => $subject->unit_code, 'level' => $subject->unit_type];
        }

        $unit = ($this->unit ?? '') === '' ? [] : ['unit' => $this->unit];
        $status = $report === 'scorecards' && $this->filtersByState() ? ['status' => $this->state] : [];

        return [...$period, ...$unit, ...$status];
    }

    private function filtersByState(): bool
    {
        return $this->state !== null && array_key_exists($this->state, ScorecardQuery::STATES);
    }

    /**
     * Reports read the scorecards of others only, never the reader's own
     * (same rule as the report catalog), so a scorecard page exports only a
     * subject inside that scope.
     */
    private function reportScopeCoversSubject(): bool
    {
        $subject = $this->subject;

        if ($subject === null) {
            return true;
        }

        $scope = app(ScorePeriodAccess::class)->viewScope($this->currentUser());

        return (new ScoreAccess($scope->units, $scope->individuals, null))->covers($subject);
    }

    /**
     * An export of another account, or of another report, does not exist here.
     */
    private function own(string $exportId): ReportExport
    {
        return ReportExport::query()
            ->where('public_id', $exportId)
            ->where('user_id', $this->currentUser()->id)
            ->whereIn('report_key', array_keys(self::REPORTS))
            ->firstOrFail();
    }

    /**
     * The filters of an export in words, without the period.
     *
     * @param  array<string, string>  $filters
     */
    private function describe(array $filters): string
    {
        $parts = [];

        if (isset($filters['unit'])) {
            $unit = $this->unitLabel($filters['unit']);
            $parts[] = isset($filters['level'])
                ? __('Unit :unit (tingkat :level)', ['unit' => $unit, 'level' => ReportFilters::LEVELS[$filters['level']] ?? $filters['level']])
                : __('Unit :unit dan unit di bawahnya', ['unit' => $unit]);
        }

        if (isset($filters['employee'])) {
            $parts[] = __('NIK :nik', ['nik' => $filters['employee']]);
        }

        if (isset($filters['status'])) {
            $parts[] = __('Status :status', ['status' => ScorecardQuery::STATES[$filters['status']] ?? $filters['status']]);
        }

        return $parts === [] ? __('Semua scorecard dalam scope Anda') : implode(' · ', $parts);
    }

    private function unitLabel(string $code): string
    {
        $name = $this->unitNames[$code] ?? null;

        return $name === null ? $code : "{$name} ({$code})";
    }

    private function reportLabel(string $key): string
    {
        return self::REPORTS[$key] ?? $key;
    }
}; ?>

@php
    $offered = $this->offered;
    $exports = $this->exports;
    $subject = $this->subject;
    $inFlight = $exports->contains(fn ($export) => $export->status->isInFlight());
    $zone = config('app.business_timezone', 'Asia/Jakarta');
    $tone = fn (ExportStatus $status): string => match ($status) {
        ExportStatus::Completed => 'success',
        ExportStatus::Failed => 'danger',
        ExportStatus::Expired => 'neutral',
        default => 'info',
    };
@endphp

<div>
    @if ($offered === [] && $errors->has('action'))
        <x-ui.alert variant="danger" :title="$errors->first('action')" />
    @endif

    @if ($offered !== [])
        <x-ui.panel id="scorecard-excel-export" :title="__('Ekspor ke Excel')" :description="__('File dibuat di latar belakang dengan laporan yang sama seperti di menu Laporan, sesuai hak akses Anda. Lembar Info mencatat periode, filter, pembuat, dan waktu pembuatan.')">
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-1 text-sm text-zinc-700 dark:text-zinc-300">
                    <p>
                        <span class="font-medium">{{ __('Isi file:') }}</span>
                        @if ($subject !== null)
                            {{ $subject->subject_name }} — {{ $this->describe($this->filtersFor('scorecards')) }}
                        @else
                            {{ __('Periode :code', ['code' => $this->period->code]) }} · {{ $this->describe($this->filtersFor('scorecards')) }}
                        @endif
                    </p>
                    @if ($subject === null)
                        <p class="text-zinc-600 dark:text-zinc-400">
                            {{ __('Filter unit di file juga memuat unit di bawahnya, sehingga barisnya bisa lebih banyak dari daftar di layar. Pencarian nama tidak ikut ke file.') }}
                            @if ($this->filtersByState())
                                {{ __('Filter status hanya berlaku untuk ringkasan scorecard.') }}
                            @endif
                        </p>
                    @endif
                    <p class="text-zinc-600 dark:text-zinc-400">{{ __('Ringkasan: satu baris per subjek (skor, rating, status approval). Rincian: satu baris per KPI (target, aktual, skor, kontribusi). Keduanya memakai perhitungan terakhir.') }}</p>
                </div>

                <div class="flex flex-wrap gap-3">
                    @foreach ($offered as $key => $label)
                        <x-ui.button variant="secondary" wire:click="export('{{ $key }}')" wire:loading.attr="disabled" wire:target="export" data-test="excel-export-{{ $key }}">
                            {{ $label }}<span class="sr-only"> {{ __('ke Excel') }}</span>
                        </x-ui.button>
                    @endforeach
                </div>

                @include('pages.administration.partials.feedback', ['keys' => ['action']])

                @if ($exports->isNotEmpty())
                    <div class="flex flex-col gap-2" @if ($inFlight) wire:poll.5s="refreshExports" @endif>
                        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Ekspor terakhir periode ini') }}</h3>
                        <p class="sr-only" aria-live="polite">{{ $inFlight ? __('Ekspor sedang dibuat.') : __('Semua ekspor di daftar ini sudah selesai diproses.') }}</p>
                        <ul role="list" class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 text-sm dark:divide-zinc-700 dark:border-zinc-700">
                            @foreach ($exports as $export)
                                <li wire:key="scorecard-export-{{ $export->public_id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2">
                                    <div class="min-w-0 flex-1">
                                        <span class="font-medium">{{ $this->reportLabel($export->report_key) }}</span>
                                        <span class="block text-xs text-zinc-600 dark:text-zinc-400">
                                            {{ $this->describe(collect($export->filters)->except('period')->all()) }} · {{ \App\Support\Ui\DisplayFormat::dateTime($export->created_at, $zone) }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <x-ui.status-badge :status="$tone($export->status)">{{ $export->status->label() }}</x-ui.status-badge>
                                        @if ($export->status === ExportStatus::Completed)
                                            <span class="text-xs text-zinc-600 dark:text-zinc-400">{{ __(':n baris', ['n' => \App\Support\Ui\DisplayFormat::number($export->rows_written)]) }}</span>
                                        @endif
                                    </div>
                                    @if ($export->failureMessage())
                                        <span class="basis-full text-xs">{{ $export->failureMessage() }}</span>
                                    @endif
                                    <div>
                                        @if ($export->isDownloadableAt(now()->toImmutable()))
                                            <x-ui.button variant="secondary" wire:click="download('{{ $export->public_id }}')">{{ __('Unduh') }}<span class="sr-only"> {{ $export->file_name }}</span></x-ui.button>
                                        @elseif ($export->status === ExportStatus::Failed)
                                            <x-ui.button variant="secondary" wire:click="retry('{{ $export->public_id }}')">{{ __('Coba ulang') }}<span class="sr-only"> {{ $this->reportLabel($export->report_key) }}</span></x-ui.button>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <p class="text-xs text-zinc-600 dark:text-zinc-400">
                    {{ __('File disimpan :hours jam lalu dihapus. Setiap unduhan tercatat di audit.', ['hours' => config('reports.retention_hours')]) }}
                    <a href="{{ route('reports.index') }}" wire:navigate class="font-medium text-brand-800 underline hover:no-underline dark:text-brand-200">{{ __('Semua ekspor ada di menu Laporan') }}</a>
                </p>
            </div>
        </x-ui.panel>
    @endif
</div>
