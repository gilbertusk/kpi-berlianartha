<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Modules\Reporting\Application\ReportCatalog;
use App\Modules\Reporting\Application\ReportFilters;
use App\Modules\Reporting\Domain\SpreadsheetNumber;
use App\Modules\Reporting\Infrastructure\Persistence\Models\ReportExport;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

/**
 * Runs reports the way the page and the export worker do, and reads an
 * exported workbook back.
 */
final class ReportHarness
{
    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, string|null>> rows keyed by column heading
     */
    public static function rows(User $user, string $report, array $filters = []): array
    {
        [$definition, $context] = app(ReportCatalog::class)->authorize($user, $report, ReportFilters::fromArray($filters));
        $columns = $definition->columns();
        $rows = [];

        foreach ($definition->rows($context) as $row) {
            $rows[] = array_combine($columns, $row);
        }

        return $rows;
    }

    /**
     * Report rows as the workbook reads back as text: numeric columns hold
     * spreadsheet numbers, so 80.0000 reads back as "80" and 101.3000 as
     * "101.3"; every other cell is the report text.
     *
     * @param  list<array<string, string|null>>  $rows  from rows()
     * @return list<list<string>>
     */
    public static function asWorkbookText(string $report, array $rows): array
    {
        $numeric = app(ReportCatalog::class)->numericColumns($report);

        return array_map(static fn (array $row): array => array_map(
            static function (?string $cell, string $heading) use ($numeric): string {
                $number = in_array($heading, $numeric, true) ? SpreadsheetNumber::from($cell) : null;

                return $number === null ? (string) $cell : (string) $number;
            },
            array_values($row),
            array_keys($row),
        ), $rows);
    }

    /**
     * The data sheet with typed values (numbers stay int/float) and the raw
     * workbook XML, for checks on cell types and sheet layout.
     *
     * @return array{sheets: list<string>, header: list<mixed>, rows: list<list<mixed>>, data_xml: string, workbook_xml: string, styles_xml: string}
     */
    public static function workbookCells(ReportExport $export): array
    {
        $local = storage_path('framework/testing/'.uniqid('export-', true).'.xlsx');
        @mkdir(dirname($local), 0777, true);
        file_put_contents($local, Storage::disk((string) $export->disk)->get((string) $export->path));

        $reader = new Reader;
        $reader->open($local);
        $names = [];
        $data = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $names[] = $sheet->getName();

            if ($sheet->getName() !== 'Data') {
                continue;
            }

            foreach ($sheet->getRowIterator() as $row) {
                $data[] = array_map(static fn ($cell): mixed => $cell->getValue(), $row->cells);
            }
        }

        $reader->close();

        $zip = new ZipArchive;
        $zip->open($local);
        $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
        $stylesXml = (string) $zip->getFromName('xl/styles.xml');
        $dataXml = (string) $zip->getFromName('xl/worksheets/sheet'.(array_search('Data', $names, true) + 1).'.xml');
        $zip->close();
        @unlink($local);

        return ['sheets' => $names, 'header' => $data[0] ?? [], 'rows' => array_slice($data, 1), 'data_xml' => $dataXml, 'workbook_xml' => $workbookXml, 'styles_xml' => $stylesXml];
    }

    /**
     * @return array{info: array<string, string>, header: list<string>, rows: list<list<string>>}
     */
    public static function workbook(ReportExport $export): array
    {
        $local = storage_path('framework/testing/'.uniqid('export-', true).'.xlsx');
        @mkdir(dirname($local), 0777, true);
        file_put_contents($local, Storage::disk((string) $export->disk)->get((string) $export->path));

        $reader = new Reader;
        $reader->open($local);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(static fn ($cell): string => (string) $cell, $row->toArray());
            }

            $sheets[$sheet->getName()] = $rows;
        }

        $reader->close();
        @unlink($local);

        $info = [];

        foreach ($sheets['Info'] ?? [] as $line) {
            $info[$line[0]] = $line[1] ?? '';
        }

        $data = $sheets['Data'] ?? [];

        return ['info' => $info, 'header' => $data[0] ?? [], 'rows' => array_slice($data, 1)];
    }
}
