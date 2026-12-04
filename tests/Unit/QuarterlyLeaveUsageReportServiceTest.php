<?php

namespace Tests\Unit;

use App\Models\Kdtph\Employee;
use App\Models\Kdtph\Group;
use App\Models\Leave\LeaveInfo;
use App\Services\Kdtph\UserPermissionGate;
use App\Services\Leave\ApproverContext;
use App\Services\Leave\LeaveApproverResolver;
use App\Services\Leave\LeaveDurationService;
use App\Services\Leave\MonthlyAttendanceMatrix;
use App\Services\Leave\MonthlyAttendanceReportService;
use App\Services\Leave\QuarterlyLeaveUsageReportService;
use App\Services\Leave\SpecialLeavePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class QuarterlyLeaveUsageReportServiceTest extends TestCase
{
    private QuarterlyLeaveUsageReportService $service;

    private ApproverContext $context;

    private int $vlTypeId;

    private int $slTypeId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['kdtphdb_new', 'kdtphdb'] as $connection) {
            config(["database.connections.{$connection}" => config('database.connections.sqlite')]);
            DB::purge($connection);
            DB::connection($connection)->setPdo(DB::connection()->getPdo());
        }

        $this->createSchema();
        $this->travelTo(CarbonImmutable::parse('2026-11-27 09:00:00', 'Asia/Manila'));

        Group::query()->insert([
            ['id' => 16, 'abbreviation' => 'ENV', 'name' => 'Environment', 'dept_id' => 1],
            ['id' => 20, 'abbreviation' => 'BOI', 'name' => 'Board of Investments', 'dept_id' => 1],
        ]);

        Employee::query()->insert([
            ['id' => 1, 'firstname' => 'Ada', 'surname' => 'Admin', 'emp_status' => 1, 'group_id' => 16],
            ['id' => 8, 'firstname' => 'Alex', 'surname' => 'Employee', 'emp_status' => 1, 'group_id' => 16],
            ['id' => 9, 'firstname' => 'Sam', 'surname' => 'Rivera', 'emp_status' => 1, 'group_id' => 20],
            ['id' => 20, 'firstname' => 'Aaron', 'surname' => 'Young', 'emp_status' => 1, 'group_id' => 16],
            ['id' => 99, 'firstname' => 'Inez', 'surname' => 'Inactive', 'emp_status' => 0, 'group_id' => 16],
        ]);

        $this->vlTypeId = (int) DB::table('leave_type')->insertGetId([
            'code' => 'VL',
            'type' => 'Vacation Leave',
        ]);
        $this->slTypeId = (int) DB::table('leave_type')->insertGetId([
            'code' => 'SL',
            'type' => 'Sick Leave',
        ]);

        $this->context = new ApproverContext(
            empId: 1,
            approvalLevel: null,
            groupCodes: [],
            isPresident: false,
            isAdmin: true,
        );

        $resolver = Mockery::mock(LeaveApproverResolver::class);
        $resolver->shouldReceive('contextFor')->andReturnUsing(fn (): ApproverContext => $this->context);
        $resolver->shouldReceive('applyEffectiveGroup')->andReturnUsing(
            fn (Employee $employee): Employee => $employee,
        );
        $resolver->shouldReceive('employeeIdsInEffectiveGroups')->andReturnUsing(
            function (array $groupIds, $excludeEmpId = null, bool $activeOnly = false): array {
                $query = Employee::query()->whereIn('group_id', $groupIds);

                if ($excludeEmpId !== null) {
                    $query->whereKeyNot($excludeEmpId);
                }

                if ($activeOnly) {
                    $query->whereActive();
                }

                return $query->pluck('id')->map(fn ($id): int => (int) $id)->all();
            },
        );
        $resolver->shouldReceive('p4EmployeeIds')->andReturn([]);

        $permissions = Mockery::mock(UserPermissionGate::class);
        $permissions->shouldReceive('canViewAllEmployeeMonthlyReport')->andReturn(false);

        $duration = new LeaveDurationService;
        $attendance = new MonthlyAttendanceReportService(
            $resolver,
            $duration,
            new MonthlyAttendanceMatrix($duration),
            new SpecialLeavePolicy,
            $permissions,
        );

        $this->service = new QuarterlyLeaveUsageReportService($attendance, $resolver, $duration);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_admin_report_counts_vacation_leave_workdays_by_month(): void
    {
        $this->seedLeave(8, $this->vlTypeId, '2026-07-01', '2026-07-10', 'confirmed');
        $this->seedLeave(8, $this->vlTypeId, '2025-02-02', '2025-02-03', 'confirmed');
        $this->seedLeave(9, $this->vlTypeId, '2026-07-13', '2026-07-13', 'confirmed', 'half_am');
        $this->seedLeave(9, $this->vlTypeId, '2026-07-04', '2026-07-04', 'confirmed', 'half_pm');
        $this->seedLeave(1, $this->vlTypeId, '2026-07-15', '2026-07-15', 'pending_conversion');
        $this->seedLeave(1, $this->vlTypeId, '2026-07-16', '2026-07-16', 'pending_approval');
        $this->seedLeave(20, $this->vlTypeId, '2026-07-01', '2026-07-02', 'converted_to_sl');
        $this->seedLeave(20, $this->slTypeId, '2026-08-03', '2026-08-04', 'confirmed');
        $this->seedLeave(99, $this->vlTypeId, '2026-07-01', '2026-07-02', 'confirmed');

        $report = $this->service->forAdmin(Employee::query()->findOrFail(1), 2026, 3);

        $this->assertSame(2026, $report['year']);
        $this->assertSame(3, $report['quarter']);
        $this->assertSame('2026-07-01', $report['period']['start_date']);
        $this->assertSame('2026-09-30', $report['period']['end_date']);
        $this->assertSame('9.00', $report['cap_days']);
        $this->assertSame([2026, 2025], $report['available_years']);
        $this->assertSame(
            [1, 8, 9, 20],
            array_map(fn (array $row): int => $row['employee']['id'], $report['rows']),
        );

        $byId = $this->rowsByEmployee($report['rows']);

        $this->assertSame('1.00', $byId[1]['months'][0]['days']);
        $this->assertSame([
            ['date' => '2026-07-15', 'days' => '1.00', 'half' => null],
        ], $byId[1]['months'][0]['dates']);
        $this->assertSame('0.00', $byId[1]['months'][1]['days']);

        $this->assertSame('8.00', $byId[8]['months'][0]['days']);
        $this->assertSame('0.00', $byId[8]['months'][1]['days']);
        $this->assertSame('0.00', $byId[8]['months'][2]['days']);
        $this->assertSame('ENV', $byId[8]['employee']['group']['abbreviation']);

        $this->assertSame('0.50', $byId[9]['months'][0]['days']);
        $this->assertSame([
            ['date' => '2026-07-13', 'days' => '0.50', 'half' => 'am'],
        ], $byId[9]['months'][0]['dates']);

        $this->assertSame('0.00', $byId[20]['months'][0]['days']);
        $this->assertSame('0.00', $byId[20]['months'][1]['days']);
    }

    public function test_leave_that_crosses_a_quarter_is_split_by_month(): void
    {
        $this->seedLeave(8, $this->vlTypeId, '2026-03-30', '2026-04-02', 'confirmed');

        $first = $this->service->forAdmin(Employee::query()->findOrFail(1), 2026, 1);
        $second = $this->service->forAdmin(Employee::query()->findOrFail(1), 2026, 2);
        $march = $this->rowsByEmployee($first['rows'])[8]['months'][2];
        $april = $this->rowsByEmployee($second['rows'])[8]['months'][0];

        $this->assertSame('2.00', $march['days']);
        $this->assertSame(['2026-03-30', '2026-03-31'], array_column($march['dates'], 'date'));
        $this->assertSame('2.00', $april['days']);
        $this->assertSame(['2026-04-01', '2026-04-02'], array_column($april['dates'], 'date'));
    }

    public function test_company_holiday_is_not_counted(): void
    {
        DB::table('kdtholiday')->insert([
            'fldDate' => '2026-07-01',
            'fldHoliday' => 'Test Holiday',
            'fldHolidayType' => 1,
            'fldLocID' => 1,
            'fldLocation' => 'KDT',
        ]);
        $this->seedLeave(8, $this->vlTypeId, '2026-07-01', '2026-07-10', 'confirmed');

        $report = $this->service->forAdmin(Employee::query()->findOrFail(1), 2026, 3);
        $july = $this->rowsByEmployee($report['rows'])[8]['months'][0];

        $this->assertSame('7.00', $july['days']);
        $this->assertNotContains('2026-07-01', array_column($july['dates'], 'date'));
    }

    public function test_future_quarter_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->forAdmin(Employee::query()->findOrFail(1), 2027, 1);
    }

    public function test_non_admin_cannot_view_the_admin_report(): void
    {
        $this->context = new ApproverContext(
            empId: 1,
            approvalLevel: 1,
            groupCodes: ['ENV'],
            isPresident: false,
            isAdmin: false,
        );

        $this->expectException(AuthorizationException::class);

        $this->service->forAdmin(Employee::query()->findOrFail(1), 2026, 3);
    }

    public function test_approver_report_includes_only_active_employees_in_designated_groups(): void
    {
        $this->context = new ApproverContext(
            empId: 1,
            approvalLevel: 1,
            groupCodes: ['ENV'],
            isPresident: false,
            isAdmin: false,
        );
        $this->seedLeave(9, $this->vlTypeId, '2026-07-13', '2026-07-13', 'confirmed');

        $report = $this->service->forApprover(Employee::query()->findOrFail(1), 2026, 3);
        $ids = array_map(fn (array $row): int => $row['employee']['id'], $report['rows']);
        sort($ids);

        $this->assertSame([1, 8, 20], $ids);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function rowsByEmployee(array $rows): array
    {
        $byId = [];

        foreach ($rows as $row) {
            $byId[(int) $row['employee']['id']] = $row;
        }

        return $byId;
    }

    private function seedLeave(
        int $empId,
        int $leaveTypeId,
        string $startDate,
        string $endDate,
        string $status,
        string $dayType = 'full',
    ): LeaveInfo {
        $duration = $dayType === 'full' ? '1.00' : '0.50';

        return LeaveInfo::query()->create([
            'emp_id' => $empId,
            'filed_by_emp_id' => $empId,
            'leave_type_id' => $leaveTypeId,
            'duration' => $duration,
            'paid_days' => $duration,
            'lwop_days' => '0.00',
            'day_type' => $dayType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'leave_reason' => 'test',
            'status' => $status,
            'confirmed_at' => $status === 'pending_approval' ? null : '2026-07-01 08:00:00',
        ]);
    }

    public function test_admin_report_omits_an_employee_inactive_in_either_database(): void
    {
        Employee::query()->insert([
            ['id' => 559, 'firstname' => 'Andrea', 'surname' => 'Jubay', 'emp_status' => 1, 'group_id' => 16],
        ]);
        DB::table('emp_prof')->insert([
            'fldEmployeeNum' => 559,
            'fldActive' => 0,
        ]);

        $report = $this->service->forAdmin(Employee::query()->findOrFail(1), 2026, 3);

        $this->assertSame(
            [1, 8, 9, 20],
            array_map(fn (array $row): int => $row['employee']['id'], $report['rows']),
        );
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('leave_info');
        Schema::dropIfExists('leave_type');
        Schema::dropIfExists('kdtholiday');
        Schema::dropIfExists('emp_prof');
        Schema::dropIfExists('employee_list');
        Schema::dropIfExists('group_list');

        Schema::create('group_list', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('abbreviation')->nullable();
            $table->string('name')->nullable();
            $table->unsignedInteger('dept_id')->default(1);
        });

        Schema::create('employee_list', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('firstname');
            $table->string('surname');
            $table->unsignedTinyInteger('emp_status')->default(1);
            $table->unsignedBigInteger('group_id')->nullable();
        });

        Schema::create('emp_prof', function (Blueprint $table): void {
            $table->increments('fldID');
            $table->unsignedBigInteger('fldEmployeeNum');
            $table->unsignedTinyInteger('fldActive')->default(1);
        });

        Schema::create('leave_type', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('type', 100);
        });

        Schema::create('leave_info', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('emp_id');
            $table->unsignedBigInteger('filed_by_emp_id');
            $table->unsignedBigInteger('leave_type_id');
            $table->decimal('duration', 8, 2);
            $table->decimal('paid_days', 8, 2)->default(0);
            $table->decimal('lwop_days', 8, 2)->default(0);
            $table->string('day_type', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->text('leave_reason');
            $table->string('status', 30);
            $table->text('cancellation_reason')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->boolean('quarterly_vl_excess_notified')->default(false);
            $table->timestamps();
        });

        Schema::create('kdtholiday', function (Blueprint $table): void {
            $table->increments('fldID');
            $table->date('fldDate')->nullable();
            $table->string('fldHoliday')->nullable();
            $table->unsignedTinyInteger('fldHolidayType')->nullable();
            $table->unsignedInteger('fldLocID')->nullable();
            $table->string('fldLocation')->nullable();
        });
    }
}
