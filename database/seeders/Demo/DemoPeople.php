<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\IdentityAccess\Application\AccessControl;
use App\Modules\IdentityAccess\Application\RoleAssignmentService;
use App\Modules\IdentityAccess\Domain\Role;
use App\Modules\IdentityAccess\Infrastructure\Persistence\Models\RoleAssignment;
use App\Modules\Organization\Application\EmployeeService;
use App\Modules\Organization\Infrastructure\Persistence\Models\Employee;
use Database\Seeders\DevelopmentIdentitySeeder;
use Database\Seeders\OrganizationReferenceSeeder;
use Illuminate\Support\Str;

/**
 * Additional fictitious [DEMO] people so every team, approval stage, and
 * module has someone to act. Same rules as DevelopmentIdentitySeeder:
 * reserved test domain, random or configured local password, local only.
 */
final class DemoPeople
{
    /**
     * local part => [name, role, scope unit code|null, employee number|null, home team code|null]
     *
     * @var array<string, array{0: string, 1: Role, 2: ?string, 3: ?string, 4: ?string}>
     */
    public const ACCOUNTS = [
        'demo.hr2' => ['[DEMO] HR Performance 2', Role::HrPerformance, 'BAL', null, null],
        'demo.tl.qc' => ['[DEMO] Team Leader QC', Role::TeamLeader, 'PROD-QC', 'DEMO-0401', 'PROD-QC'],
        'demo.tl.ppic' => ['[DEMO] Team Leader Admin PPIC', Role::TeamLeader, 'COMSUP-ADMIN-PPIC', 'DEMO-0501', 'COMSUP-ADMIN-PPIC'],
        'demo.tl.flexo' => ['[DEMO] Team Leader Flexo', Role::TeamLeader, 'PROD-FLEXO', 'DEMO-0601', 'PROD-FLEXO'],
        'demo.tl.design' => ['[DEMO] Team Leader Design A', Role::TeamLeader, 'COMSUP-DESIGN-A', 'DEMO-0701', 'COMSUP-DESIGN-A'],
        'demo.tl.costing' => ['[DEMO] Team Leader R&D Costing', Role::TeamLeader, 'COMSUP-RND-COSTING', 'DEMO-0801', 'COMSUP-RND-COSTING'],
        'demo.staff.sales2' => ['[DEMO] Staff Sales 2', Role::Employee, null, 'DEMO-0103', 'COMSUP-SALES'],
        'demo.staff.ar2' => ['[DEMO] Staff Account Receivable 2', Role::Employee, null, 'DEMO-0203', 'ACC-AR'],
        'demo.staff.woven2' => ['[DEMO] Operator Woven 2', Role::Employee, null, 'DEMO-0303', 'PROD-WOVEN'],
        'demo.staff.woven3' => ['[DEMO] Operator Woven 3', Role::Employee, null, 'DEMO-0304', 'PROD-WOVEN'],
        'demo.staff.qc' => ['[DEMO] Inspektor QC', Role::Employee, null, 'DEMO-0402', 'PROD-QC'],
        'demo.staff.flexo' => ['[DEMO] Operator Flexo', Role::Employee, null, 'DEMO-0602', 'PROD-FLEXO'],
        'demo.staff.design' => ['[DEMO] Desainer A', Role::Employee, null, 'DEMO-0702', 'COMSUP-DESIGN-A'],
    ];

    public function __construct(
        private DemoContext $context,
        private EmployeeService $employees,
        private RoleAssignmentService $roles,
    ) {}

    public function seed(string $password): void
    {
        $actor = $this->context->systemActor();
        $effectiveFrom = OrganizationReferenceSeeder::effectiveFrom();
        $grantFrom = max($effectiveFrom, $this->context->today());
        $reason = '[DEMO] Data uji fiktif';

        foreach (self::ACCOUNTS as $localPart => [$name, $role, $scopeCode, $employeeNumber, $homeTeamCode]) {
            $email = "{$localPart}@".DevelopmentIdentitySeeder::EMAIL_DOMAIN;
            $user = User::query()->where('email', $email)->first();

            if ($user === null) {
                $user = new User;
                $user->forceFill([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'email_verified_at' => now(),
                ])->save();
            }

            if ($employeeNumber !== null && $homeTeamCode !== null && ! Employee::query()->where('employee_number', $employeeNumber)->exists()) {
                $employee = $this->employees->register($actor, $employeeNumber, $name, $this->context->unitId($homeTeamCode), $effectiveFrom, null, $reason);
                $employee->forceFill(['user_id' => $user->id])->save();
            }

            $this->grantOnce($user, $role, $scopeCode, $grantFrom, $reason);

            if ($employeeNumber !== null && $role !== Role::Employee) {
                $this->grantOnce($user, Role::Employee, null, $grantFrom, $reason);
            }
        }

        app(AccessControl::class)->flush();
    }

    public static function password(?string $configured): string
    {
        return is_string($configured) && $configured !== '' ? $configured : Str::password(20, symbols: false);
    }

    private function grantOnce(User $user, Role $role, ?string $scopeCode, string $effectiveFrom, string $reason): void
    {
        $unitId = $scopeCode === null ? null : $this->context->unitId($scopeCode);

        $exists = RoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('role', $role->value)
            ->where('organization_unit_id', $unitId)
            ->whereNull('revoked_at')
            ->exists();

        if (! $exists) {
            $this->roles->grant($this->context->systemActor(), $user->id, $role, $unitId, $effectiveFrom, null, $reason);
        }
    }
}
