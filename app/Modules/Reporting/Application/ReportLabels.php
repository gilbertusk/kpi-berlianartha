<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Application;

use App\Modules\IdentityAccess\Application\Grant;
use App\Modules\IdentityAccess\Domain\Role;
use App\Modules\Organization\Domain\UnitType;
use App\Modules\PeriodAssignment\Domain\SubjectType;

/**
 * Words for the stored codes that report rows show, so a report reads the
 * same as the screens. Filters keep using the codes; only the cell text is
 * translated. An unknown code is shown as it is rather than hidden.
 */
final class ReportLabels
{
    /** @var array<string, string> */
    public const ACTUAL_SOURCES = ['manual' => 'Manual', 'import' => 'Import', 'correction' => 'Koreksi'];

    public static function subjectType(SubjectType|string|null $type): ?string
    {
        if ($type instanceof SubjectType) {
            return $type->label();
        }

        return $type === null ? null : (SubjectType::tryFrom($type)?->label() ?? $type);
    }

    public static function unitType(?string $type): ?string
    {
        return $type === null ? null : (UnitType::tryFrom($type)?->label() ?? $type);
    }

    public static function role(?string $role): ?string
    {
        return $role === null ? null : (Role::tryFrom($role)?->label() ?? $role);
    }

    public static function grantSource(?string $source): ?string
    {
        return match ($source) {
            null => null,
            Grant::SOURCE_ASSIGNMENT => 'Penugasan role',
            Grant::SOURCE_DELEGATION => 'Delegasi',
            default => $source,
        };
    }

    /**
     * @param  list<string>  $sources
     */
    public static function actualSources(array $sources): string
    {
        return implode(', ', array_map(static fn (string $source): string => self::ACTUAL_SOURCES[$source] ?? $source, $sources));
    }
}
