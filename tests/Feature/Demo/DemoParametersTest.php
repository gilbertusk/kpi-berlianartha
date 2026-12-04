<?php

declare(strict_types=1);

use App\Modules\Notification\Domain\ReminderRule;
use App\Modules\Production\Domain\ShiftCalendar;
use App\Modules\Quality\Application\NcrService;
use App\Modules\Scoring\Domain\ScorecardPolicy;
use App\Support\Demo\DemoParameters;
use Illuminate\Support\Facades\Config;

beforeEach(function (): void {
    Config::set('scoring.policies', []);
    Config::set('dashboard.red_kpi_score_below', null);
    Config::set('notifications.reminder_rules', []);
    Config::set('production.shift_calendars', []);
    Config::set('quality.severities', []);
});

test('demo parameters are applied only in the local environment with the flag on', function (string $environment, bool $flag, bool $applied): void {
    Config::set('demo.enabled', $flag);

    $result = DemoParameters::applyIfAllowed($environment);

    expect($result)->toBe($applied)
        ->and(Config::get('scoring.policies') !== [])->toBe($applied)
        ->and(Config::get('production.shift_calendars') !== [])->toBe($applied)
        ->and(Config::get('notifications.reminder_rules') !== [])->toBe($applied)
        ->and(Config::get('dashboard.red_kpi_score_below') !== null)->toBe($applied)
        ->and(Config::get('quality.severities') !== [])->toBe($applied);
})->with([
    'local with flag' => ['local', true, true],
    'local without flag' => ['local', false, false],
    'testing with flag' => ['testing', true, false],
    'staging with flag' => ['staging', true, false],
    'production with flag' => ['production', true, false],
]);

test('every demo parameter passes the same validation as a real decision and is labelled as demo', function (): void {
    foreach (Config::get('demo.scoring.policies') as $policy) {
        $parsed = ScorecardPolicy::fromArray($policy);
        expect($parsed->signoffReference)->toContain('LOCAL-DEMO');
    }

    foreach (Config::get('demo.notifications.reminder_rules') as $rule) {
        expect(ReminderRule::fromArray($rule)->signoffReference)->toContain('LOCAL-DEMO');
    }

    foreach (Config::get('demo.production.shift_calendars') as $calendar) {
        ShiftCalendar::fromArray($calendar);
        expect($calendar['label'])->toContain('[DEMO]');
    }

    Config::set('demo.enabled', true);
    DemoParameters::applyIfAllowed('local');

    expect(NcrService::rules()->severities)->toBe(['DEMO-MINOR', 'DEMO-MAYOR', 'DEMO-KRITIS']);
});

test('the committed business configuration stays empty: demo values never leak into it', function (): void {
    $scoring = require config_path('scoring.php');
    $production = require config_path('production.php');
    $notifications = require config_path('notifications.php');
    $quality = require config_path('quality.php');

    expect($scoring['policies'])->toBe([])
        ->and($production['shift_calendars'])->toBe([])
        ->and($notifications['reminder_rules'])->toBe([])
        ->and($quality['severities'])->toBe([]);
});

test('the production security gate fails when DEMO parameters are switched on or a DEMO value is configured', function (array $config): void {
    config(['app.debug' => false, 'app.url' => 'https://kpi.example.test', 'session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax', ...$config]);

    $this->artisan('ops:security-check', ['--strict' => true])
        ->expectsOutputToContain('Tidak ada parameter DEMO')
        ->assertFailed();
})->with([
    'flag on' => [['demo.enabled' => true]],
    'demo scoring policy' => [['scoring.policies' => [['signoff_reference' => 'LOCAL-DEMO — bukan keputusan bisnis']]]],
    'demo shift calendar' => [['production.shift_calendars' => [['label' => '[DEMO] 3 shift']]]],
    'demo quality code' => [['quality.severities' => ['DEMO-MINOR']]],
    'demo reminder' => [['notifications.reminder_rules' => [['signoff_reference' => 'LOCAL-DEMO']]]],
]);

test('the production security gate passes when no DEMO parameter is present', function (): void {
    config(['app.debug' => false, 'app.url' => 'https://kpi.example.test', 'session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax', 'demo.enabled' => false]);

    $this->artisan('ops:security-check', ['--strict' => true])->assertSuccessful();
});
