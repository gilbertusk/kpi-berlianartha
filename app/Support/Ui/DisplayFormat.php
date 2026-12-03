<?php

declare(strict_types=1);

namespace App\Support\Ui;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Indonesian display of stored values. Display only: stored values, imports,
 * exports, and form input keep their own canonical formats (dot decimal,
 * YYYY-MM-DD). Numbers round half up to two fraction digits with integer
 * arithmetic, so 57.345 shows as 57,35 regardless of float rounding.
 */
final class DisplayFormat
{
    public const EMPTY = '—';

    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const SHOWN_DIGITS = 2;

    public static function number(int|float|string|null $value): string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return self::EMPTY;
        }

        // Up to 15 integer digits stay inside int range after scaling; longer input is shown as it is.
        if (preg_match('/^(-?)(\d{1,15})(?:\.(\d+))?$/', $text, $matches) !== 1) {
            return $text;
        }

        // Keep one extra digit to round half up on the absolute value.
        $fraction = str_pad(substr($matches[3] ?? '', 0, self::SHOWN_DIGITS + 1), self::SHOWN_DIGITS + 1, '0');
        $scale = 10 ** self::SHOWN_DIGITS;
        $hundredths = (int) $matches[2] * $scale + intdiv((int) $fraction + 5, 10);
        $whole = intdiv($hundredths, $scale);
        $decimals = rtrim(str_pad((string) ($hundredths % $scale), self::SHOWN_DIGITS, '0', STR_PAD_LEFT), '0');
        $sign = $matches[1] === '-' && $hundredths !== 0 ? '-' : '';

        return $sign.number_format($whole, 0, ',', '.').($decimals === '' ? '' : ','.$decimals);
    }

    public static function percent(int|float|string|null $value): string
    {
        $shown = self::number($value);

        return $shown === self::EMPTY ? $shown : $shown.'%';
    }

    /**
     * A business date (YYYY-MM-DD), for example 1 Nov 2026.
     */
    public static function date(?string $date): string
    {
        if ($date === null || trim($date) === '') {
            return self::EMPTY;
        }

        $parsed = self::parseDate($date);

        return $parsed === null ? $date : self::dayMonthYear($parsed);
    }

    /**
     * An inclusive business date range: 1–30 Nov 2026, 15 Nov – 14 Des 2026.
     */
    public static function dateRange(?string $start, ?string $end): string
    {
        $from = self::parseDate($start);
        $to = self::parseDate($end);

        if ($from === null || $to === null) {
            return self::date($start).' – '.self::date($end);
        }

        if ($from->format('Y-m') === $to->format('Y-m')) {
            return $from->format('j').'–'.self::dayMonthYear($to);
        }

        if ($from->format('Y') === $to->format('Y')) {
            return $from->format('j').' '.self::month($from).' – '.self::dayMonthYear($to);
        }

        return self::dayMonthYear($from).' – '.self::dayMonthYear($to);
    }

    /**
     * A moment in the business timezone, for example 12 Okt 2026, 08.00.
     */
    public static function dateTime(?DateTimeInterface $moment, string $timezone): string
    {
        if ($moment === null) {
            return self::EMPTY;
        }

        $local = DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone($timezone));

        return self::dayMonthYear($local).', '.$local->format('H.i');
    }

    /**
     * Like dateTime() with seconds, for security audit views: 12 Okt 2026, 08.00.05.
     */
    public static function dateTimeSeconds(?DateTimeInterface $moment, string $timezone): string
    {
        if ($moment === null) {
            return self::EMPTY;
        }

        $local = DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone($timezone));

        return self::dayMonthYear($local).', '.$local->format('H.i.s');
    }

    private static function parseDate(?string $date): ?DateTimeImmutable
    {
        if ($date === null) {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }

    private static function dayMonthYear(DateTimeInterface $date): string
    {
        return $date->format('j').' '.self::month($date).' '.$date->format('Y');
    }

    private static function month(DateTimeInterface $date): string
    {
        return self::MONTHS[(int) $date->format('n') - 1];
    }
}
