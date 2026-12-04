<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Organization\Infrastructure\Persistence\Models\OrganizationUnit;
use App\Modules\Shared\Application\Audit\Actor;
use App\Modules\Shared\Application\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Database\Seeders\DevelopmentIdentitySeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Shared helpers for the local demo seeders: accounts, units, dates, and
 * temporary CSV files. Every value created through it is synthetic.
 */
final class DemoContext
{
    public const SIGNOFF = 'LOCAL-DEMO-NOT-BUSINESS-APPROVAL';

    public const SOURCE = 'local-demo';

    public function __construct(
        public readonly BusinessTime $time,
        public readonly ?Command $command,
    ) {}

    public function user(string $localPart): User
    {
        return User::query()->where('email', "{$localPart}@".DevelopmentIdentitySeeder::EMAIL_DOMAIN)->firstOrFail();
    }

    public function actor(User $user): Actor
    {
        return new Actor($user->id, Actor::system('seeder', self::class)->audit);
    }

    public function systemActor(): Actor
    {
        return Actor::system('seeder', self::class);
    }

    public function unitId(string $code): int
    {
        $id = OrganizationUnit::query()->where('code', $code)->value('id');

        if ($id === null) {
            throw new RuntimeException("Organization unit [{$code}] is missing.");
        }

        return (int) $id;
    }

    public function today(): string
    {
        return $this->time->businessDate(CarbonImmutable::now());
    }

    /**
     * A business date relative to today, e.g. daysFromToday(-3).
     */
    public function daysFromToday(int $days): string
    {
        return $this->date($this->today())->addDays($days)->format('Y-m-d');
    }

    /**
     * First day of the month $offset months from the current month.
     */
    public function monthStart(int $offset): CarbonImmutable
    {
        return $this->date($this->today())->startOfMonth()->addMonthsNoOverflow($offset);
    }

    public function date(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $value) ?? throw new RuntimeException("Invalid date [{$value}].");
    }

    /**
     * Writes a CSV with the given header and rows to a temporary file.
     *
     * @param  list<string>  $header
     * @param  list<string>  $rows
     */
    public function csv(array $header, array $rows): string
    {
        $path = storage_path('framework/cache/demo-'.Str::random(24).'.csv');
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, implode(',', $header)."\n".implode("\n", $rows)."\n");

        return $path;
    }

    public function info(string $message): void
    {
        $this->command?->info($message);
    }
}
