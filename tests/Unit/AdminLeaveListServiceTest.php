<?php

namespace Tests\Unit;

use App\Enums\Leave\LeaveStatus;
use App\Models\Kdtph\Employee;
use App\Models\Leave\LeaveInfo;
use App\Models\Leave\LeaveType;
use App\Services\Leave\AdminLeaveListService;
use App\Services\Leave\ApproverContext;
use App\Services\Leave\LeaveApproverResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class AdminLeaveListServiceTest extends TestCase
{
    private AdminLeaveListService $service;

    private int $leaveTypeId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.kdtphdb_new' => config('database.connections.sqlite')]);
        DB::purge('kdtphdb_new');
        DB::connection('kdtphdb_new')->setPdo(DB::connection()->getPdo());

        $this->createSchema();

        $this->leaveTypeId = (int) LeaveType::query()->create([
            'code' => 'VL',
            'type' => 'Vacation Leave',
        ])->id;

        $resolver = Mockery::mock(LeaveApproverResolver::class);
        $resolver->shouldReceive('contextFor')->andReturn(new ApproverContext(
            empId: 1,
            approvalLevel: null,
            groupCodes: [],
            isPresident: false,
            isAdmin: true,
        ));
        $resolver->shouldReceive('applyEffectiveGroup');

        $this->service = new AdminLeaveListService($resolver);
    }

    public function test_month_keeps_leaves_whose_period_overlaps_that_calendar_month(): void
    {
        $this->seedLeave(8, '2026-06-01', '2026-06-01');
        $this->seedLeave(9, '2026-05-28', '2026-06-02');
        $this->seedLeave(20, '2026-05-01', '2026-07-31');
        $this->seedLeave(21, '2026-06-30', '2026-07-02');
        $this->seedLeave(22, '2026-05-01', '2026-05-31');
        $this->seedLeave(23, '2026-07-01', '2026-07-01');
        $this->seedLeave(24, '2026-06-15', '2026-06-15', LeaveStatus::Rejected);

        $page = $this->service->paginateForAdmin(
            $this->admin(),
            null,
            null,
            50,
            'desc',
            null,
            null,
            '2026-06',
        );

        $this->assertEqualsCanonicalizing(
            [8, 9, 20, 21],
            $page->getCollection()->pluck('emp_id')->all(),
        );
    }

    public function test_omitted_month_does_not_filter_by_period(): void
    {
        $this->seedLeave(22, '2026-05-01', '2026-05-31');
        $this->seedLeave(23, '2026-07-01', '2026-07-01');

        $page = $this->service->paginateForAdmin(
            $this->admin(),
            null,
            null,
            50,
            'desc',
        );

        $this->assertEqualsCanonicalizing(
            [22, 23],
            $page->getCollection()->pluck('emp_id')->all(),
        );
    }

    private function admin(): Employee
    {
        $admin = new Employee;
        $admin->id = 1;

        return $admin;
    }

    private function seedLeave(
        int $empId,
        string $startDate,
        string $endDate,
        LeaveStatus $status = LeaveStatus::Confirmed,
    ): void {
        LeaveInfo::query()->create([
            'emp_id' => $empId,
            'filed_by_emp_id' => $empId,
            'leave_type_id' => $this->leaveTypeId,
            'duration' => '1.00',
            'paid_days' => '1.00',
            'lwop_days' => '0.00',
            'day_type' => 'full',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'leave_reason' => 'test',
            'status' => $status,
            'confirmed_at' => '2026-06-01 08:00:00',
        ]);
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('leave_approval_requirement');
        Schema::dropIfExists('leave_info');
        Schema::dropIfExists('leave_type');
        Schema::dropIfExists('employee_list');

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
            $table->dateTime('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_approval_requirement', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('leave_id');
            $table->timestamps();
        });

        Schema::create('employee_list', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('firstname');
            $table->string('surname');
        });
    }
}
