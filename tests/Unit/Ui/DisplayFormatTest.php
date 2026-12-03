<?php

declare(strict_types=1);

use App\Support\Ui\DisplayFormat;

test('a stored decimal is shown with a comma and at most two fraction digits', function (?string $stored, string $shown): void {
    expect(DisplayFormat::number($stored))->toBe($shown);
})->with([
    'four decimals' => ['101.3000', '101,3'],
    'whole' => ['110.0000', '110'],
    'rounds half up to two digits' => ['57.3450', '57,35'],
    'two digits kept' => ['0.0500', '0,05'],
    'thousands get a dot' => ['1500000.2500', '1.500.000,25'],
    'negative' => ['-2.5000', '-2,5'],
    'negative rounds away from zero' => ['-0.0050', '-0,01'],
    'tiny negative rounds to zero without sign' => ['-0.0040', '0'],
    'missing' => [null, '—'],
    'empty' => ['', '—'],
]);

test('a value that is not a plain decimal is shown as it is', function (): void {
    expect(DisplayFormat::number('N/A'))->toBe('N/A')
        ->and(DisplayFormat::number('Band uji 4'))->toBe('Band uji 4');
});

test('a percentage keeps the percent sign after the number', function (): void {
    expect(DisplayFormat::percent('95.5000'))->toBe('95,5%')
        ->and(DisplayFormat::percent(null))->toBe('—');
});

test('a business date is shown in Indonesian', function (): void {
    expect(DisplayFormat::date('2026-11-01'))->toBe('1 Nov 2026')
        ->and(DisplayFormat::date(null))->toBe('—')
        ->and(DisplayFormat::date('bukan tanggal'))->toBe('bukan tanggal');
});

test('a range inside one month names the month once', function (): void {
    expect(DisplayFormat::dateRange('2026-11-01', '2026-11-30'))->toBe('1–30 Nov 2026')
        ->and(DisplayFormat::dateRange('2026-11-15', '2026-12-14'))->toBe('15 Nov – 14 Des 2026')
        ->and(DisplayFormat::dateRange('2026-12-01', '2027-01-31'))->toBe('1 Des 2026 – 31 Jan 2027');
});

test('a moment is shown in the business timezone in Indonesian', function (): void {
    $moment = new DateTimeImmutable('2026-10-12 01:00:00', new DateTimeZone('UTC'));

    expect(DisplayFormat::dateTime($moment, 'Asia/Jakarta'))->toBe('12 Okt 2026, 08.00')
        ->and(DisplayFormat::dateTime(null, 'Asia/Jakarta'))->toBe('—');
});

test('an audit moment keeps its seconds', function (): void {
    $moment = new DateTimeImmutable('2026-10-12 01:00:05', new DateTimeZone('UTC'));

    expect(DisplayFormat::dateTimeSeconds($moment, 'Asia/Jakarta'))->toBe('12 Okt 2026, 08.00.05')
        ->and(DisplayFormat::dateTimeSeconds(null, 'Asia/Jakarta'))->toBe('—');
});

test('an empty date and an oversized number never break the page', function (): void {
    expect(DisplayFormat::date(''))->toBe('—')
        ->and(DisplayFormat::dateRange('', '2026-11-30'))->toBe('— – 30 Nov 2026')
        ->and(DisplayFormat::number('12345678901234567890.5'))->toBe('12345678901234567890.5')
        ->and(DisplayFormat::number('99999999999999.9999'))->toBe('100.000.000.000.000');
});
