<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Local demo parameters — NOT business decisions
|--------------------------------------------------------------------------
|
| Synthetic values that let the local preview show every feature while the
| real decisions are still open (DEC-004 scoring and rating bands, DEC-009
| reminders, DEC-015 shift calendar, DEC-006/016 quality taxonomies, red-KPI
| threshold). They are applied only when BOTH hold:
|
|   APP_ENV=local  and  KPI_DEMO_PARAMETERS=true
|
| (App\Support\Demo\DemoParameters, registered in AppServiceProvider). Every
| label and sign-off reference says DEMO; none of these values may be copied
| into config/scoring.php, config/notifications.php, config/production.php,
| config/quality.php, or config/dashboard.php without a business sign-off.
|
*/

$signoff = 'LOCAL-DEMO — bukan keputusan bisnis';

return [

    'enabled' => (bool) env('KPI_DEMO_PARAMETERS', false),

    'scoring' => [
        'policies' => [[
            'key' => 'demo-lokal',
            'version' => 1,
            'signoff_reference' => $signoff,
            'effective_from' => '2026-01-01',
            'effective_until' => null,
            'late_data_rule' => 'include',
            'not_applicable_weight_rule' => 'redistribute_proportionally',
            'contribution_rounding' => ['mode' => 'half_up', 'scale' => 4],
            'final_rounding' => ['mode' => 'half_up', 'scale' => 2],
            'rating_bands' => [
                ['key' => 'demo-d', 'label' => '[DEMO] Perlu perbaikan', 'min' => null, 'max' => '70'],
                ['key' => 'demo-c', 'label' => '[DEMO] Cukup', 'min' => '70', 'max' => '85'],
                ['key' => 'demo-b', 'label' => '[DEMO] Baik', 'min' => '85', 'max' => '100'],
                ['key' => 'demo-a', 'label' => '[DEMO] Sangat baik', 'min' => '100', 'max' => null],
            ],
        ]],
    ],

    'dashboard' => [
        'red_kpi_score_below' => '80',
    ],

    'notifications' => [
        'reminder_rules' => [
            ['id' => 'demo-actual-due', 'type' => 'period_deadline', 'signoff_reference' => $signoff, 'offset_days' => -2, 'stage' => 'actual_submission', 'audience_role' => 'employee', 'escalate_to_role' => null],
            ['id' => 'demo-verification-due', 'type' => 'period_deadline', 'signoff_reference' => $signoff, 'offset_days' => -1, 'stage' => 'verification', 'audience_role' => 'team_leader', 'escalate_to_role' => null],
            ['id' => 'demo-ca-due', 'type' => 'corrective_action_due', 'signoff_reference' => $signoff, 'offset_days' => -1, 'stage' => null, 'audience_role' => null, 'escalate_to_role' => null],
            ['id' => 'demo-ca-overdue', 'type' => 'corrective_action_overdue', 'signoff_reference' => $signoff, 'offset_days' => 2, 'stage' => null, 'audience_role' => null, 'escalate_to_role' => 'department_head'],
        ],
    ],

    'production' => [
        'shift_calendars' => [[
            'version' => 'demo-3x8',
            'effective_from' => '2026-01-01',
            'label' => '[DEMO] 3 shift x 8 jam — bukan kalender resmi',
            'overnight_operational_date' => 'start',
            'shifts' => [
                ['code' => 'S1', 'start' => '07:00', 'end' => '15:00'],
                ['code' => 'S2', 'start' => '15:00', 'end' => '23:00'],
                ['code' => 'S3', 'start' => '23:00', 'end' => '07:00'],
            ],
        ]],
    ],

    'quality' => [
        'severities' => ['DEMO-MINOR', 'DEMO-MAYOR', 'DEMO-KRITIS'],
        'defect_categories' => ['DEMO-WARNA', 'DEMO-UKURAN', 'DEMO-TEKS', 'DEMO-JAHITAN', 'DEMO-KEMASAN'],
        'root_cause_methods' => ['DEMO-5WHY', 'DEMO-FISHBONE'],
    ],

];
