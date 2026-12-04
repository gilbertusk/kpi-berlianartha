<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\IdentityAccess\Application\AccessControl;
use App\Modules\Notification\Application\ReminderService;
use App\Modules\Shared\Application\Outbox\OutboxProcessor;
use App\Modules\Shared\Application\Time\BusinessTime;
use App\Modules\Shared\Infrastructure\Persistence\Models\OutboxMessage;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoKpiSetup;
use Database\Seeders\Demo\DemoOperations;
use Database\Seeders\Demo\DemoPeople;
use Database\Seeders\Demo\DemoPeriods;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use RuntimeException;
use Throwable;

/**
 * A complete DEMO dataset for the local preview: extra people for every
 * module, DEMO KPIs and templates for all 21 teams, four monthly periods in
 * different stages, scores, approvals, a correction, and data for team
 * review, receivables, production/PPIC, quality, commercial records,
 * integrations, and notifications.
 *
 * Requires APP_ENV=local and KPI_DEMO_PARAMETERS=true (DEMO scoring rules,
 * rating bands, shift calendar, reminders, quality codes). Nothing here is
 * a business decision; every record is labelled [DEMO]/DEMO-.
 */
final class DemoFullDatasetSeeder extends Seeder
{
    public function run(BusinessTime $time): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoFullDatasetSeeder may only run in the local environment.');
        }

        if (Config::array('scoring.policies') === [] || Config::array('production.shift_calendars') === []) {
            throw new RuntimeException('Set KPI_DEMO_PARAMETERS=true (local only) so the DEMO scoring rules and shift calendar are loaded.');
        }

        $context = new DemoContext($time, $this->command);
        $effectiveFrom = OrganizationReferenceSeeder::effectiveFrom();

        app(DemoPeople::class, ['context' => $context])->seed(DemoPeople::password(Config::get('identity.development_seed_password')));
        app(AccessControl::class)->flush();
        app(DemoKpiSetup::class, ['context' => $context])->seed($effectiveFrom);
        app(DemoPeriods::class, ['context' => $context])->seed();
        app(DemoOperations::class, ['context' => $context])->seed();

        $this->deliverNotifications($context);
    }

    /**
     * Processes the outbox in-process so approval, return, correction, and
     * corrective-action notifications appear without a running queue worker,
     * then runs the DEMO reminder rules once.
     */
    private function deliverNotifications(DemoContext $context): void
    {
        $processor = app(OutboxProcessor::class);
        $processed = 0;

        OutboxMessage::query()
            ->whereNull('processed_at')
            ->whereNull('failed_at')
            ->orderBy('id')
            ->pluck('public_id')
            ->each(function (string $id) use ($processor, &$processed): void {
                try {
                    $processor->process($id);
                    $processed++;
                } catch (Throwable) {
                    // A consumer failure stays visible in the outbox and on the health panel.
                }
            });

        $reminders = app(ReminderService::class)->run(CarbonImmutable::now());

        $context->info(sprintf('[DEMO] Notifikasi: %d event outbox diproses; pengingat: %s.', $processed, json_encode($reminders)));
    }
}
