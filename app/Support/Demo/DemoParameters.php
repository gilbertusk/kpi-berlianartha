<?php

declare(strict_types=1);

namespace App\Support\Demo;

use Illuminate\Support\Facades\Config;

/**
 * Overlays the synthetic parameters of config/demo.php onto the business
 * configuration for the local preview only. Outside APP_ENV=local, or with
 * KPI_DEMO_PARAMETERS off, nothing changes and every open decision keeps
 * blocking its feature as before.
 */
final class DemoParameters
{
    private const LOCAL = 'local';

    /**
     * @return bool whether the demo parameters were applied
     */
    public static function applyIfAllowed(string $environment): bool
    {
        if ($environment !== self::LOCAL || Config::get('demo.enabled') !== true) {
            return false;
        }

        Config::set('scoring.policies', Config::array('demo.scoring.policies'));
        Config::set('dashboard.red_kpi_score_below', Config::get('demo.dashboard.red_kpi_score_below'));
        Config::set('notifications.reminder_rules', Config::array('demo.notifications.reminder_rules'));
        Config::set('production.shift_calendars', Config::array('demo.production.shift_calendars'));
        Config::set('quality.severities', Config::array('demo.quality.severities'));
        Config::set('quality.defect_categories', Config::array('demo.quality.defect_categories'));
        Config::set('quality.root_cause_methods', Config::array('demo.quality.root_cause_methods'));

        return true;
    }

    /**
     * Whether the flag is on or any business parameter carries a DEMO value
     * (sign-off reference, label, or code). Used by the production security
     * gate so a demo overlay can never pass for an approved decision.
     */
    public static function present(): bool
    {
        if (Config::get('demo.enabled') === true) {
            return true;
        }

        $configured = [
            Config::get('scoring.policies', []),
            Config::get('notifications.reminder_rules', []),
            Config::get('production.shift_calendars', []),
            Config::get('quality.severities', []),
            Config::get('quality.defect_categories', []),
            Config::get('quality.root_cause_methods', []),
            Config::get('dashboard.red_kpi_score_below'),
        ];

        return self::mentionsDemo($configured);
    }

    private static function mentionsDemo(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::mentionsDemo($item)) {
                    return true;
                }
            }

            return false;
        }

        return is_string($value) && preg_match('/\bDEMO\b|LOCAL-DEMO/i', $value) === 1;
    }
}
