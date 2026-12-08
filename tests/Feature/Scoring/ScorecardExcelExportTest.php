<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Domain\Role;
use App\Modules\IdentityAccess\Infrastructure\Persistence\Models\RoleAssignment;
use App\Modules\Reporting\Domain\ExportStatus;
use App\Modules\Reporting\Domain\ReportFormat;
use App\Modules\Reporting\Infrastructure\Persistence\Models\ReportExport;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\AccessFixtures;
use Tests\Support\ReportHarness;
use Tests\Support\ScorecardScenario;
use Tests\Support\WorkflowScenario;

/*
 * Excel export from the scorecard pages. The page fills in the period and its
 * filters (or the subject), and the export runs through the report export
 * queue: the file holds the same rows as the report with those filters, in
 * the account's report scope, and nobody gets more than the report page
 * would give them.
 */

beforeEach(function (): void {
    $this->travelTo(AccessFixtures::now());
    Storage::fake('s3');
    $this->scenario = new ScorecardScenario;
    $this->period = $this->scenario->period;

    ScorecardScenario::enablePolicy();
    $this->scenario->standardActuals();
    $this->scenario->calculate();

    $this->panel = fn (array $props = []): array => ['periodId' => $this->period->public_id, ...$props];
});

/**
 * @return list<string> subject codes of the data sheet, in file order
 */
function exportedSubjects(ReportExport $export): array
{
    return array_values(array_unique(array_column(ReportHarness::workbook($export)['rows'], 2)));
}

test('HR exports the scorecards of the period page to Excel with its unit and status filters', function (): void {
    $hr = $this->scenario->hr();

    Livewire::withQueryParams(['unit' => 'PROD-WOVEN', 'status' => 'complete'])
        ->actingAs($hr)
        ->test('pages::scorecards.period', ['period' => $this->period])
        ->assertSee('Ekspor ke Excel')
        ->assertSee('Unit Woven (PROD-WOVEN) dan unit di bawahnya')
        ->assertSee('Status Lengkap');

    Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)(['unit' => 'PROD-WOVEN', 'state' => 'complete']))
        ->call('export', 'scorecards')
        ->assertHasNoErrors()
        ->assertSee('Ekspor masuk antrean')
        ->assertSee('Selesai')
        ->assertSee('Unduh');

    $export = ReportExport::query()->where('user_id', $hr->id)->sole();
    $filters = ['period' => $this->period->public_id, 'unit' => 'PROD-WOVEN', 'status' => 'complete'];
    $expected = ReportHarness::rows($hr, 'scorecards', $filters);

    expect($export->report_key)->toBe('scorecards')
        ->and($export->format)->toBe(ReportFormat::Xlsx)
        ->and($export->status)->toBe(ExportStatus::Completed)
        ->and($export->filters)->toBe($filters)
        ->and(ReportHarness::workbook($export)['rows'])->toBe(ReportHarness::asWorkbookText('scorecards', $expected))
        // W-002 has no actual (incomplete) and AR-001 is in another unit.
        ->and(exportedSubjects($export))->toEqualCanonicalizing(['W-001', 'PROD-WOVEN']);
});

test('the KPI detail export keeps the unit filter and leaves out the scorecard status', function (): void {
    $hr = $this->scenario->hr();

    Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)(['unit' => 'ACC-AR', 'state' => 'complete']))
        ->assertSee('Filter status hanya berlaku untuk ringkasan scorecard.')
        ->call('export', 'kpi_lines')
        ->assertHasNoErrors();

    $export = ReportExport::query()->where('user_id', $hr->id)->sole();
    $filters = ['period' => $this->period->public_id, 'unit' => 'ACC-AR'];

    expect($export->report_key)->toBe('kpi_lines')
        ->and($export->filters)->toBe($filters)
        ->and(ReportHarness::workbook($export)['rows'])->toHaveCount(count(ReportHarness::rows($hr, 'kpi_lines', $filters)))
        ->and(exportedSubjects($export))->toBe(['AR-001']);
});

test('a scorecard page exports exactly its subject', function (): void {
    $hr = $this->scenario->hr();
    $employee = $this->scenario->assignment('W-001');
    $team = $this->scenario->assignment('PROD-WOVEN');

    Livewire::actingAs($hr)->test('pages::scorecards.show', ['period' => $this->period, 'assignment' => $employee->public_id])
        ->assertSee('Ekspor ke Excel')
        ->assertSee('NIK W-001');

    Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)(['assignmentId' => $employee->public_id]))
        ->call('export', 'kpi_lines')
        ->assertHasNoErrors();

    $export = ReportExport::query()->where('user_id', $hr->id)->sole();

    expect($export->filters)->toBe(['period' => $this->period->public_id, 'employee' => 'W-001'])
        ->and(exportedSubjects($export))->toBe(['W-001']);

    // A unit scorecard is pinned by its unit and level, so the units below it stay out.
    $leader = $this->scenario->leader;

    Livewire::actingAs($leader)->test('pages::scorecards.excel-export', ($this->panel)(['assignmentId' => $team->public_id]))
        ->call('export', 'scorecards')
        ->assertHasNoErrors();

    $teamExport = ReportExport::query()->where('user_id', $leader->id)->sole();

    expect($teamExport->filters)->toBe(['period' => $this->period->public_id, 'unit' => 'PROD-WOVEN', 'level' => 'team'])
        ->and(exportedSubjects($teamExport))->toBe(['PROD-WOVEN']);
});

test('the export is offered only where the account may use the report for that scorecard', function (): void {
    $staff = $this->scenario->staff;
    $own = $this->scenario->assignment('W-001')->public_id;

    // Employees read their own scorecard but have no reports.
    Livewire::actingAs($staff)->test('pages::scorecards.period', ['period' => $this->period])->assertDontSee('Ekspor ke Excel');
    Livewire::actingAs($staff)->test('pages::scorecards.show', ['period' => $this->period, 'assignment' => $own])->assertDontSee('Ekspor ke Excel');

    // A team leader exports the team, never an individual scorecard.
    Livewire::actingAs($this->scenario->leader)->test('pages::scorecards.period', ['period' => $this->period])->assertSee('Ekspor ke Excel');
    Livewire::actingAs($this->scenario->leader)->test('pages::scorecards.excel-export', ($this->panel)(['assignmentId' => $own]))->assertDontSee('Ekspor ke Excel');

    // A unit outside the report scope hides the panel instead of failing the page.
    $manager = AccessFixtures::userWithRole(Role::DepartmentHead, 'PROD');
    Livewire::actingAs($manager)->test('pages::scorecards.excel-export', ($this->panel)(['unit' => 'ACC-AR']))->assertDontSee('Ekspor ke Excel');
    Livewire::actingAs($manager)->test('pages::scorecards.excel-export', ($this->panel)(['unit' => 'PROD']))->assertSee('Ekspor ke Excel');

    expect(ReportExport::query()->count())->toBe(0);
});

test('forged export, download, and retry actions are refused', function (): void {
    $hr = $this->scenario->hr();
    $staff = $this->scenario->staff;

    // No reports for the employee, even when the action is sent by hand:
    // nothing is queued and the panel explains instead of failing the page.
    Livewire::actingAs($staff)->test('pages::scorecards.excel-export', ($this->panel)())
        ->call('export', 'scorecards')
        ->assertHasErrors('action')
        ->assertSee('Akses Anda ke laporan ini sudah berubah');

    // Only the two scorecard reports can be asked for here.
    Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)())
        ->call('export', 'audit_log')
        ->assertNotFound();

    // A unit outside the scope of the account is refused when exporting.
    Livewire::actingAs(AccessFixtures::userWithRole(Role::DepartmentHead, 'PROD'))
        ->test('pages::scorecards.excel-export', ($this->panel)(['unit' => 'ACC-AR']))
        ->call('export', 'scorecards')
        ->assertHasErrors('action');

    expect(ReportExport::query()->count())->toBe(0);

    // The export of another account does not exist for this panel.
    Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)())->call('export', 'scorecards');
    $export = ReportExport::query()->where('user_id', $hr->id)->sole();
    $other = $this->scenario->leader;

    Livewire::actingAs($other)->test('pages::scorecards.excel-export', ($this->panel)())->call('download', $export->public_id)->assertNotFound();
    Livewire::actingAs($other)->test('pages::scorecards.excel-export', ($this->panel)())->call('retry', $export->public_id)->assertNotFound();
    Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)())
        ->call('download', $export->public_id)
        ->assertRedirectContains('/reports/exports/'.$export->public_id);
});

test('a queued export is shown once, polled until done, and listed only on its own period', function (): void {
    Queue::fake();
    $hr = $this->scenario->hr();

    $panel = Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)())
        ->assertDontSeeHtml('wire:poll')
        ->call('export', 'scorecards')
        ->call('export', 'scorecards')
        ->assertSee('Dalam antrean')
        ->assertSeeHtml('wire:poll.5s="refreshExports"');

    expect(ReportExport::query()->where('user_id', $hr->id)->count())->toBe(1);

    // Exports of other reports or periods belong to the report page, not here.
    $export = ReportExport::query()->where('user_id', $hr->id)->sole();
    ReportExport::query()->whereKey($export->id)->update(['filters' => json_encode(['period' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])]);

    $panel->call('refreshExports')->assertDontSee('Dalam antrean')->assertDontSeeHtml('wire:poll');
});

test('a poll after the account lost its reports stops with a message instead of an error page', function (): void {
    Queue::fake();
    $hr = $this->scenario->hr();

    $panel = Livewire::actingAs($hr)->test('pages::scorecards.excel-export', ($this->panel)())
        ->call('export', 'scorecards')
        ->assertSeeHtml('wire:poll.5s="refreshExports"');

    // HR loses every role while the export is queued.
    RoleAssignment::query()->where('user_id', $hr->id)->delete();
    WorkflowScenario::flushAccess();

    $panel->call('refreshExports')
        ->assertOk()
        ->assertHasErrors('action')
        ->assertSee('Akses Anda ke laporan ini sudah berubah')
        ->assertDontSeeHtml('wire:poll');
});
