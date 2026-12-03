<?php

declare(strict_types=1);

use App\Support\Ui\AuditLabels;

test('a known audit action reads as an Indonesian sentence', function (): void {
    expect(AuditLabels::action('assessment_period.status_changed'))->toBe('Status periode berubah')
        ->and(AuditLabels::action('target.revision_drafted'))->toBe('Revisi target dibuat')
        ->and(AuditLabels::action('scorecard.calculation_run'))->toBe('Scorecard dihitung');
});

test('an action without a label is still readable and never empty', function (): void {
    expect(AuditLabels::action('integration_exception.decided'))->toBe('Integration exception decided')
        ->and(AuditLabels::action(null))->toBe('—')
        ->and(AuditLabels::action(''))->toBe('—');
});

test('changed fields and values are shown in plain words', function (): void {
    expect(AuditLabels::field('assignment_reference_date'))->toBe('Tanggal acuan penugasan')
        ->and(AuditLabels::field('some_new_key'))->toBe('Some new key')
        ->and(AuditLabels::value(true))->toBe('Ya')
        ->and(AuditLabels::value(false))->toBe('Tidak')
        ->and(AuditLabels::value([]))->toBe('—')
        ->and(AuditLabels::value(null))->toBe('—')
        ->and(AuditLabels::value('review'))->toBe('review')
        ->and(AuditLabels::value(['a' => 1]))->toBe('{"a":1}');
});

test('every audit action recorded by period, KPI, target, actual, scorecard, and correction services has a label', function (): void {
    $sources = glob(dirname(__DIR__, 3).'/app/Modules/{PeriodAssignment,KpiGovernance,Target,ActualEvidence,Scoring,Workflow}/Application/*.php', GLOB_BRACE) ?: [];
    $actions = [];

    foreach ($sources as $source) {
        preg_match_all("/'((?:assessment_period|workflow|scorecard|scorecard_review|kpi_definition|kpi_template|target|target_import|actual|actual_import|evidence|correction)\.[a-z_]+(?:ed|_run|opened))'/", (string) file_get_contents($source), $matches);
        $actions = [...$actions, ...$matches[1]];
    }

    $actions = array_values(array_unique($actions));
    $unlabelled = array_values(array_filter($actions, fn (string $action): bool => AuditLabels::action($action) === ucfirst(str_replace(['.', '_'], ' ', $action))));

    expect($actions)->not->toBeEmpty()
        ->and($unlabelled)->toBe([]);
});
