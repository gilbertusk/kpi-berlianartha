<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Domain;

/**
 * Turns the exact decimal text of a report cell into a number a spreadsheet
 * can sum and chart, when that loses nothing. Values with more significant
 * digits than a double prints back exactly (PHP prints 14) stay text, so a
 * large amount is never silently rounded. Anything that is not a plain
 * decimal (codes, words, formulas) gives null and is written as text.
 */
final class SpreadsheetNumber
{
    public const MAX_SIGNIFICANT_DIGITS = 14;

    /** D: "$" must not match before a trailing newline. */
    private const DECIMAL = '/^-?\d+(?:\.\d+)?$/D';

    public static function from(?string $value): int|float|null
    {
        if ($value === null || preg_match(self::DECIMAL, $value) !== 1) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $fraction = rtrim($fraction, '0');

        if (strlen(ltrim($whole.$fraction, '0')) > self::MAX_SIGNIFICANT_DIGITS) {
            return null;
        }

        return $fraction === '' ? (int) $value : (float) $value;
    }
}
