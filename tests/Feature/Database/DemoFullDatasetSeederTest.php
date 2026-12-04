<?php

declare(strict_types=1);

use App\Modules\Accounting\Infrastructure\Persistence\Models\ArSnapshot;
use App\Modules\KpiGovernance\Infrastructure\Persistence\Models\KpiTemplate;
use App\Modules\Notification\Infrastructure\Persistence\Models\UserNotification;
use App\Modules\PeriodAssignment\Domain\PeriodStatus;
use App\Modules\PeriodAssignment\Infrastructure\Persistence\Models\AssessmentPeriod;
use App\Modules\Production\Infrastructure\Persistence\Models\ProductionBatch;
use App\Modules\Quality\Infrastructure\Persistence\Models\QualityNcr;
use App\Modules\Scoring\Infrastructure\Persistence\Models\ScorecardCalculation;
use App\Modules\TeamReview\Infrastructure\Persistence\Models\TeamReviewIssue;
use App\Modules\Workflow\Domain\ReviewState;
use App\Modules\Workflow\Infrastructure\Persistence\Models\CorrectionRequest;
use App\Modules\Workflow\Infrastructure\Persistence\Models\ScorecardReview;
use App\Support\Demo\DemoParameters;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoFullDatasetSeeder;
use Database\Seeders\DevelopmentIdentitySeeder;
use Database\Seeders\OrganizationReferenceSeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');
    Config::set('evidence.scanner', 'local-unscanned');
    Config::set('organization.reference_effective_from', '2026-01-01');
    Config::set('identity.development_seed_password', 'local-only-password');
    $this->travelTo(CarbonImmutable::parse('2026-12-04 03:00', 'UTC'));
});

test('the full local demo covers every period stage and module and is idempotent', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    Config::set('demo.enabled', true);
    DemoParameters::applyIfAllowed('local');
    $this->seed(OrganizationReferenceSeeder::class);
    $this->seed(DevelopmentIdentitySeeder::class);

    $this->seed(DemoFullDatasetSeeder::class);

    // Ordered explicitly: PostgreSQL returns updated rows in a different physical order than SQLite.
    expect(AssessmentPeriod::query()->orderBy('code')->pluck('status', 'code')->map->value->all())->toBe([
        'DEMO-2026-09' => PeriodStatus::Locked->value,
        'DEMO-2026-10' => PeriodStatus::Review->value,
        'DEMO-2026-11' => PeriodStatus::InProgress->value,
        'DEMO-2026-12' => PeriodStatus::Open->value,
    ])
        ->and(KpiTemplate::query()->where('code', 'like', 'DEMO-TPL-%')->count())->toBe(42)   // employee + team scorecard per team
        ->and(ScorecardCalculation::query()->whereNotNull('rating_label')->count())->toBeGreaterThan(0)
        ->and(ScorecardReview::query()->pluck('state')->map->value->unique()->sort()->values()->all())
        ->toEqualCanonicalizing([ReviewState::InReview->value, ReviewState::Reviewed->value, ReviewState::Calibrated->value, ReviewState::FinalApproved->value, ReviewState::Returned->value])
        ->and(CorrectionRequest::query()->pluck('status')->map->value->sort()->values()->all())->toBe(['approved', 'pending'])
        ->and(TeamReviewIssue::query()->count())->toBe(3)
        ->and(ArSnapshot::query()->count())->toBe(1)
        ->and(ProductionBatch::query()->count())->toBe(6)
        ->and(QualityNcr::query()->count())->toBe(3)
        ->and(UserNotification::query()->count())->toBeGreaterThan(0);

    $counts = [AssessmentPeriod::query()->count(), ScorecardCalculation::query()->count(), QualityNcr::query()->count(), ProductionBatch::query()->count()];

    $this->seed(DemoFullDatasetSeeder::class);

    expect([AssessmentPeriod::query()->count(), ScorecardCalculation::query()->count(), QualityNcr::query()->count(), ProductionBatch::query()->count()])->toBe($counts);
});

test('the full demo refuses to run without the local DEMO parameters', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    Config::set('scoring.policies', []);

    expect(fn () => app()->call([app(DemoFullDatasetSeeder::class), 'run']))->toThrow(RuntimeException::class, 'KPI_DEMO_PARAMETERS');
});

test('the full demo refuses every non-local environment', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    expect(fn () => app()->call([app(DemoFullDatasetSeeder::class), 'run']))->toThrow(RuntimeException::class, 'local environment');
})->with(['testing', 'staging', 'production']);
