<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Writers;

use App\Modules\Reporting\Application\ExportMetadata;
use App\Modules\Reporting\Application\ExportWriter;
use App\Modules\Reporting\Application\TooManyRows;
use App\Modules\Reporting\Domain\CellSanitizer;
use App\Modules\Reporting\Domain\SpreadsheetNumber;
use Closure;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Streams rows into an .xlsx file: a sheet "Data" with the report rows,
 * opened first, and a sheet "Info" with the export metadata. Rows are
 * written as they arrive, so memory does not grow with the size of the
 * report.
 *
 * Cells of the report's numeric columns are written as numbers when that
 * keeps every digit (see SpreadsheetNumber); all other cells are text,
 * neutralized against spreadsheet formulas. The header row is bold, frozen,
 * and filterable, and columns get a width from their heading.
 */
final class XlsxExportWriter implements ExportWriter
{
    private const PROGRESS_EVERY = 500;

    private const MIN_WIDTH = 10.0;

    private const MAX_WIDTH = 45.0;

    /** Name columns hold people, units, and KPI names: wider from the start. */
    private const NAME_WIDTH = 28.0;

    /** Whole numbers; a decimal format would show "100." in Excel. */
    private const INTEGER_FORMAT = '#,##0';

    /** Up to 4 decimals without trailing zeros, thousands separated. */
    private const DECIMAL_FORMAT = '#,##0.####';

    /**
     * @param  list<string>  $numericColumns
     */
    public function __construct(private readonly array $numericColumns = []) {}

    public function write(string $path, ExportMetadata $metadata, array $columns, iterable $rows, Closure $progress, int $maxRows): int
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $written = 0;

        try {
            $data = $writer->getCurrentSheet()->setName('Data');
            $this->layOut($data, $columns);
            $writer->addRow(Row::fromValuesWithStyle(CellSanitizer::row($columns), new Style(fontBold: true, backgroundColor: 'E4E4E7')));

            $numeric = array_flip(array_keys(array_intersect($columns, $this->numericColumns)));
            $formats = [new Style(format: self::INTEGER_FORMAT), new Style(format: self::DECIMAL_FORMAT)];

            foreach ($rows as $row) {
                if ($written >= $maxRows) {
                    throw new TooManyRows;
                }

                $writer->addRow(new Row(array_map(
                    fn (?string $value, int $index): Cell => $this->cell($value, isset($numeric[$index]) ? $formats : null),
                    $row,
                    array_keys($row),
                )));
                $written++;

                if ($written % self::PROGRESS_EVERY === 0) {
                    $progress($written);
                }
            }

            $data->setAutoFilter(new AutoFilter(0, 1, max(count($columns) - 1, 0), max($written + 1, 1)));

            $info = $writer->addNewSheetAndMakeItCurrent()->setName('Info');
            $info->setColumnWidth(24, 1);
            $info->setColumnWidth(80, 2);

            foreach ($metadata->lines() as [$label, $value]) {
                $writer->addRow(new Row([
                    Cell::fromValue(CellSanitizer::clean($label), new Style(fontBold: true)),
                    Cell::fromValue(CellSanitizer::clean($value), new Style(shouldWrapText: true)),
                ]));
            }
        } finally {
            $writer->close();
        }

        $progress($written);

        return $written;
    }

    /**
     * A number cell when the column is numeric and the value is a plain
     * decimal that fits; text otherwise.
     *
     * @param  array{0: Style, 1: Style}|null  $formats  integer and decimal formats of a numeric column
     */
    private function cell(?string $value, ?array $formats): Cell
    {
        if ($formats !== null && ($parsed = SpreadsheetNumber::from($value)) !== null) {
            return Cell::fromValue($parsed, is_int($parsed) ? $formats[0] : $formats[1]);
        }

        return Cell::fromValue(CellSanitizer::clean($value));
    }

    /**
     * Freezes the header row and sizes each column from its heading, so the
     * sheet is readable when it opens. Rows are streamed, so widths cannot
     * depend on the values.
     *
     * @param  list<string>  $columns
     */
    private function layOut(Sheet $sheet, array $columns): void
    {
        $sheet->setSheetView((new SheetView)->withFreezeRow(2)->withTabSelected(true));

        foreach ($columns as $index => $heading) {
            $width = max(self::MIN_WIDTH, mb_strlen($heading) + 4.0, str_starts_with($heading, 'Nama') ? self::NAME_WIDTH : 0.0);
            $sheet->setColumnWidth(min(self::MAX_WIDTH, $width), $index + 1);
        }
    }
}
