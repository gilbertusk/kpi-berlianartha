<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Modules\KpiGovernance\Application\KpiDefinitionService;
use App\Modules\KpiGovernance\Application\KpiTemplateService;
use App\Modules\KpiGovernance\Infrastructure\Persistence\Models\KpiDefinition;
use App\Modules\KpiGovernance\Infrastructure\Persistence\Models\KpiTemplate;

/**
 * Publishes the DEMO KPI definitions and one employee template per team
 * (DemoKpiCatalog), effective from $effectiveFrom so past demo periods are
 * covered. HR drafts and submits; Management reviews and publishes.
 */
final class DemoKpiSetup
{
    public function __construct(
        private DemoContext $context,
        private KpiDefinitionService $definitions,
        private KpiTemplateService $templates,
    ) {}

    public function seed(string $effectiveFrom): void
    {
        $author = $this->context->actor($this->context->user('dev.hr'));
        $reviewer = $this->context->actor($this->context->user('dev.management'));

        foreach (DemoKpiCatalog::TEAMS as $teamCode => $kpis) {
            $templateCode = "DEMO-TPL-{$teamCode}";

            if (KpiTemplate::query()->where('code', $templateCode)->exists()) {
                continue;
            }

            $unitId = $this->context->unitId($teamCode);
            $weights = [];

            foreach ($kpis as [$suffix, $name, $unit, $valueType, $direction, , $weight]) {
                $code = "DEMO-{$teamCode}-{$suffix}";
                $existing = KpiDefinition::query()->where('code', $code)->first();

                if ($existing !== null) {
                    $weights[(int) $existing->versions()->where('status', 'published')->value('id')] = $weight;

                    continue;
                }

                $draft = $this->definitions->createDraft($author, $code, $unitId, $this->content($name, $unit, $valueType, $direction, $effectiveFrom), changeReason: '[DEMO] Fixture lokal sintetis');
                $submitted = $this->definitions->submitForReview($author, $draft->id, $draft->lock_version);
                $published = $this->definitions->publish($reviewer, $submitted->id, $submitted->lock_version);
                $weights[$published->id] = $weight;
            }

            $template = $this->templates->createTemplate($author, $templateCode, "[DEMO] Scorecard {$teamCode}", $unitId, 'employee', null, 'Fixture lokal sintetis; bukan template bisnis resmi.');
            $template = $this->templates->updateDraftHeader($author, $template->id, $template->lock_version, 'Fixture lokal sintetis; bukan template bisnis resmi.', DemoContext::SIGNOFF, $effectiveFrom);

            foreach ($weights as $definitionVersionId => $weight) {
                $this->templates->addItem($author, $template->id, $template->fresh()->lock_version, $definitionVersionId, $weight, '[DEMO]', true, null);
            }

            $submitted = $this->templates->submitForReview($author, $template->id, $template->fresh()->lock_version);
            $this->templates->publish($reviewer, $submitted->id, $submitted->lock_version);

            $this->teamTemplate($teamCode, $unitId, $kpis[0], $effectiveFrom);
        }

        $this->context->info('[DEMO] KPI dan template: '.count(DemoKpiCatalog::TEAMS).' team, 3 KPI individu + 1 KPI team per team.');
    }

    /**
     * A team scorecard with one team-level KPI (the team's first catalogue
     * KPI, assessed for the whole team), so unit scores and trends show.
     *
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}  $kpi
     */
    private function teamTemplate(string $teamCode, int $unitId, array $kpi, string $effectiveFrom): void
    {
        $author = $this->context->actor($this->context->user('dev.hr'));
        $reviewer = $this->context->actor($this->context->user('dev.management'));
        [$suffix, $name, $unit, $valueType, $direction] = $kpi;
        $code = "DEMO-{$teamCode}-TEAM-{$suffix}";

        $draft = $this->definitions->createDraft($author, $code, $unitId, [
            ...$this->content("{$name} (team)", $unit, $valueType, $direction, $effectiveFrom),
            'evaluation_subject' => 'team',
        ], changeReason: '[DEMO] Fixture lokal sintetis');
        $submitted = $this->definitions->submitForReview($author, $draft->id, $draft->lock_version);
        $published = $this->definitions->publish($reviewer, $submitted->id, $submitted->lock_version);

        $template = $this->templates->createTemplate($author, "DEMO-TPL-TEAM-{$teamCode}", "[DEMO] Scorecard team {$teamCode}", $unitId, 'team', null, 'Fixture lokal sintetis; bukan template bisnis resmi.');
        $template = $this->templates->updateDraftHeader($author, $template->id, $template->lock_version, 'Fixture lokal sintetis; bukan template bisnis resmi.', DemoContext::SIGNOFF, $effectiveFrom);
        $this->templates->addItem($author, $template->id, $template->fresh()->lock_version, $published->id, '100', '[DEMO]', true, null);
        $submitted = $this->templates->submitForReview($author, $template->id, $template->fresh()->lock_version);
        $this->templates->publish($reviewer, $submitted->id, $submitted->lock_version);
    }

    /**
     * @return array<string, mixed>
     */
    private function content(string $name, string $unit, string $valueType, string $direction, string $effectiveFrom): array
    {
        $inverse = $direction === 'lower_is_better';

        return [
            'name' => "[DEMO] {$name}",
            'purpose' => 'Preview alur sistem KPI menggunakan data sintetis.',
            'description' => 'KPI demonstrasi lokal dari daftar kandidat PRD. Target, bobot, dan aturan skor adalah contoh, bukan keputusan bisnis.',
            'process_owner' => '[DEMO] Pemilik proses sintetis',
            'data_owner' => '[DEMO] Pemilik data sintetis',
            'evaluation_subject' => 'employee',
            'unit' => $unit,
            'value_type' => $valueType,
            'direction' => $direction,
            'frequency' => 'monthly',
            'aggregation' => 'average',
            'decimal_places' => $valueType === 'integer' ? 0 : 2,
            'formula_description' => $inverse ? '[DEMO] Target dibagi aktual dikali 100.' : '[DEMO] Aktual dibagi target dikali 100.',
            'numerator_definition' => '[DEMO] Nilai aktual sintetis.',
            'denominator_definition' => '[DEMO] Target sintetis.',
            'score_strategy' => $inverse ? 'inverse_ratio_to_target' : 'ratio_to_target',
            'score_strategy_version' => 1,
            'score_parameters' => [
                'missing_data_rule' => 'block_until_provided',
                'rounding_mode' => 'half_up',
                'rounding_scale' => 2,
                'score_floor' => '0',
                'score_cap' => '120',
                'zero_target_rule' => 'not_applicable',
                ...($inverse ? ['zero_actual_rule' => 'score_cap'] : []),
            ],
            'data_source' => '[DEMO] Seeder lokal',
            'input_method' => 'manual',
            'evidence_requirement' => 'optional',
            'evidence_description' => '[DEMO] Laporan pendukung bila ada.',
            'exception_policy' => '[DEMO] Missing data ditahan; N/A memerlukan catatan.',
            'target_rule' => '[DEMO] Target tetap untuk preview lokal.',
            'approval_chain' => '[DEMO] HR mengajukan, Management mereview.',
            'signoff_reference' => DemoContext::SIGNOFF,
            'effective_from' => $effectiveFrom,
        ];
    }
}
