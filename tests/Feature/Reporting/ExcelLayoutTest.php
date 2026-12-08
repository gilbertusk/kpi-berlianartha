<?php

declare(strict_types=1);

use App\Modules\Reporting\Application\ExportService;
use App\Modules\Reporting\Application\HasNumericColumns;
use App\Modules\Reporting\Application\ReportCatalog;
use App\Modules\Reporting\Infrastructure\Persistence\Models\ReportExport;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AccessFixtures;
use Tests\Support\ReportHarness;
use Tests\Support\WorkflowScenario;

/*
 * The Excel file is meant to be worked with: score, weight, and quantity
 * columns are numbers a spreadsheet can sum, codes read as words, unit
 * names stand next to unit codes, and the data sheet opens first with a
 * bold, frozen, filterable header. Values stay equal to the report.
 */

beforeEach(function (): void {
    $this->travelTo(AccessFixtures::now());
    Storage::fake('s3');
    $this->scenario = new WorkflowScenario;
    $this->hr = $this->scenario->hr();
    $this->filters = ['period' => $this->scenario->period->public_id];
});

function excelExport(object $test, string $report): ReportExport
{
    return app(ExportService::class)->request(WorkflowScenario::actor($test->hr), $test->hr, $report, 'xlsx', $test->filters)->refresh();
}

/**
 * @param  list<mixed>  $header
 * @param  list<mixed>  $row
 */
function cellOf(array $header, array $row, string $column): mixed
{
    return $row[array_search($column, $header, true)];
}

test('score and weight columns are numbers equal to the stored decimals; codes stay text', function (): void {
    $file = ReportHarness::workbookCells(excelExport($this, 'kpi_lines'));
    $expected = collect(ReportHarness::rows($this->hr, 'kpi_lines', $this->filters))->firstWhere('Kode subjek', 'W-001');
    $row = collect($file['rows'])->first(fn (array $cells): bool => cellOf($file['header'], $cells, 'Kode subjek') === 'W-001');

    foreach (['Bobot', 'Target', 'Skor KPI', 'Kontribusi'] as $column) {
        $value = cellOf($file['header'], $row, $column);

        expect(is_int($value) || is_float($value))->toBeTrue("{$column} is not a number")
            ->and((float) $value)->toBe((float) $expected[$column]);
    }

    expect(cellOf($file['header'], $row, 'Kode subjek'))->toBe('W-001')
        ->and(cellOf($file['header'], $row, 'Kode KPI'))->toBeString()
        ->and(cellOf($file['header'], $row, 'Jenis subjek'))->toBe('Pegawai')
        ->and(cellOf($file['header'], $row, 'Nama unit'))->toBe($this->scenario->scorecards->assignment('W-001')->unit_name);
});

test('the scorecard summary labels codes and adds unit names', function (): void {
    $file = ReportHarness::workbookCells(excelExport($this, 'scorecards'));
    $team = collect($file['rows'])->first(fn (array $cells): bool => cellOf($file['header'], $cells, 'Kode subjek') === 'PROD-WOVEN');

    expect(cellOf($file['header'], $team, 'Jenis subjek'))->toBe('Unit')
        ->and(cellOf($file['header'], $team, 'Tipe unit'))->toBe('Team')
        ->and(cellOf($file['header'], $team, 'Nama unit'))->toBe('Woven')
        // 110.0000 is a whole number, so the cell is an integer.
        ->and(cellOf($file['header'], $team, 'Skor berlaku'))->toBe(110)
        ->and(cellOf($file['header'], $team, 'Putaran'))->toBe(1)
        // A hash made of hex digits is not a number column.
        ->and(cellOf($file['header'], $team, 'Input hash'))->toBeString();
});

test('the data sheet opens first with a bold, frozen, filterable header and sized columns', function (): void {
    $export = excelExport($this, 'scorecards');
    $file = ReportHarness::workbookCells($export);
    $columns = count($file['header']);
    $lastColumn = chr(ord('A') + $columns - 1);

    expect($file['sheets'])->toBe(['Data', 'Info'])
        ->and($file['data_xml'])->toContain('ySplit="1"')
        ->and($file['data_xml'])->toContain('state="frozen"')
        ->and($file['data_xml'])->toContain('tabSelected="true"')
        ->and($file['data_xml'])->toContain('<autoFilter ref="A1:'.$lastColumn.($export->rows_written + 1).'"/>')
        ->and(substr_count($file['data_xml'], 'customWidth="true"'))->toBe($columns)
        // Numbers carry a display format; the header row a bold style.
        ->and($file['data_xml'])->toMatch('/<c r="J2" s="\d+"><v>[\d.]+<\/v><\/c>/')
        // Whole numbers get a format without a decimal point, so Excel does not show "100.".
        // #,##0 is Excel's built-in format 3, referenced by id rather than written out.
        ->and($file['styles_xml'])->toContain('numFmtId="3"')
        ->and($file['styles_xml'])->toContain('formatCode="#,##0.####"');

    // Metadata stays on the Info sheet, unchanged.
    expect(ReportHarness::workbook($export)['info']['Laporan'])->toBe('Scorecard per subjek');
});

test('every numeric column a report declares is one of its columns', function (): void {
    $reports = app(ReportCatalog::class)->availableTo($this->hr);

    expect(collect($reports)->filter(fn ($report): bool => $report instanceof HasNumericColumns))->not->toBeEmpty();

    foreach ($reports as $report) {
        if ($report instanceof HasNumericColumns) {
            expect(array_diff($report->numericColumns(), $report->columns()))->toBe([], $report->key().' declares an unknown numeric column');
        }
    }
});

test('report rows show words instead of stored codes', function (): void {
    $kpis = collect(ReportHarness::rows($this->hr, 'kpi_definitions', $this->filters))->firstWhere('Kode KPI', 'SC-QUALITY');
    $completeness = collect(ReportHarness::rows($this->hr, 'completeness', $this->filters))->firstWhere('Kode subjek', 'W-001');
    $ratings = collect(ReportHarness::rows($this->hr, 'rating_distribution', $this->filters));

    expect($kpis['Status versi'])->toBe('Published')
        ->and($kpis['Subjek penilaian'])->toBe('Employee')
        ->and($kpis['Satuan'])->toBe('Persen (%)')
        ->and($kpis['Frekuensi'])->toBe('Bulanan')
        ->and($kpis['Agregasi'])->toBe('Rata-rata')
        ->and($kpis['Metode input'])->toBe('Manual')
        ->and($completeness['Jenis subjek'])->toBe('Pegawai')
        ->and($completeness['Sumber'])->toBe('Manual')
        ->and($ratings->pluck('Jenis subjek')->unique()->sort()->values()->all())->toBe(['Pegawai', 'Unit']);

    $this->scenario->approve($this->scenario->manager, 'W-001', 'Sesuai');
    $history = collect(ReportHarness::rows($this->hr, 'approval_history', $this->filters))->sole();

    expect($history['Role'])->toBe('Department Head/Manager')
        ->and($history['Sumber grant'])->toBe('Penugasan role');
});
