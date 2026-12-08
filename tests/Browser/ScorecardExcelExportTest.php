<?php

declare(strict_types=1);

use App\Modules\Reporting\Domain\ExportStatus;
use App\Modules\Reporting\Infrastructure\Persistence\Models\ReportExport;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AccessFixtures;
use Tests\Support\BrowserJourney;
use Tests\Support\WorkflowScenario;

/*
 * The Excel export panel of the scorecard page follows the filters chosen on
 * the page in a real browser: the unit picked in the list reaches the export
 * request, and the finished file is offered for download on the same page.
 */

beforeEach(function (): void {
    $this->travelTo(AccessFixtures::now());
    Storage::fake('s3');
    $this->scenario = new WorkflowScenario;
});

test('HR exports the scorecards of the chosen unit to Excel from the scorecard page', function (): void {
    $hr = $this->scenario->hr();
    $period = $this->scenario->period;
    $this->actingAs($hr);

    BrowserJourney::open(route('scorecards.period', $period))
        ->assertSee('Semua scorecard dalam scope Anda')
        ->select('unit', 'PROD-WOVEN')
        ->waitForText('Unit Woven (PROD-WOVEN) dan unit di bawahnya')
        ->click('[data-test="excel-export-scorecards"]')
        ->waitForText('Ekspor masuk antrean.')
        ->assertSee('Unduh')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    $export = ReportExport::query()->where('user_id', $hr->id)->sole();

    expect($export->report_key)->toBe('scorecards')
        ->and($export->filters)->toBe(['period' => $period->public_id, 'unit' => 'PROD-WOVEN'])
        ->and($export->status)->toBe(ExportStatus::Completed);
});
