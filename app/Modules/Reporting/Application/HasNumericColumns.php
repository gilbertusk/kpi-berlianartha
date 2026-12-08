<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Application;

/**
 * A report whose listed columns hold numbers (scores, weights, quantities,
 * amounts, counts). Excel writes those cells as numbers so they can be
 * summed and charted; every other column stays text, so codes made of
 * digits (employee numbers, invoices, lots) keep their leading zeros.
 */
interface HasNumericColumns
{
    /**
     * @return list<string> headings from columns()
     */
    public function numericColumns(): array;
}
