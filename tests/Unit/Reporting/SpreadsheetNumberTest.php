<?php

declare(strict_types=1);

use App\Modules\Reporting\Domain\SpreadsheetNumber;

/*
 * A report cell becomes a spreadsheet number only when the double keeps
 * every digit; otherwise it stays exact text.
 */

test('plain decimals become numbers without losing digits', function (?string $text, int|float $number): void {
    expect(SpreadsheetNumber::from($text))->toBe($number);
})->with([
    'stored score' => ['83.6000', 83.6],
    'integer with zero fraction' => ['100.0000', 100],
    'integer' => ['42', 42],
    'negative' => ['-12.5000', -12.5],
    'zero' => ['0.0000', 0],
    'small' => ['0.0001', 0.0001],
    'money with cents' => ['1500000.25', 1500000.25],
    'fourteen significant digits' => ['1234567890.1234', 1234567890.1234],
    'leading zeros are not significant' => ['0000123.5', 123.5],
]);

test('values a double cannot hold exactly, and non-numbers, stay text', function (?string $text): void {
    expect(SpreadsheetNumber::from($text))->toBeNull();
})->with([
    'fifteen significant digits' => ['12345678901.2345'],
    'large integer' => ['123456789012345678'],
    'empty' => [''],
    'null' => [null],
    'word' => ['estimasi nol'],
    'not applicable' => ['N/A'],
    'thousands separator' => ['1,500'],
    'exponent' => ['1e5'],
    'formula' => ['=1+1'],
    'leading plus' => ['+5'],
    'trailing dot' => ['5.'],
    'leading dot' => ['.5'],
    'spaces' => [' 5'],
    'trailing newline' => ['12'.PHP_EOL],
]);

test('every numeric value a double keeps prints back to the same decimal', function (): void {
    mt_srand(20261208);

    for ($i = 0; $i < 2000; $i++) {
        $whole = (string) mt_rand(0, 9_999_999_999);
        $fraction = str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
        $text = (mt_rand(0, 1) === 1 ? '-' : '').$whole.'.'.$fraction;
        $number = SpreadsheetNumber::from($text);

        if ($number === null) {
            continue;
        }

        $expected = rtrim(rtrim($text, '0'), '.');
        $expected = $expected === '-0' ? '0' : $expected;

        expect(rtrim(rtrim(number_format((float) $number, 4, '.', ''), '0'), '.'))->toBe($expected === '' ? '0' : $expected);
    }
});
