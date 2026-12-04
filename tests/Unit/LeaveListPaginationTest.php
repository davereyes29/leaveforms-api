<?php

namespace Tests\Unit;

use App\Enums\Leave\LeaveStatus;
use App\Models\Leave\LeaveInfo;
use App\Models\Leave\LeaveType;
use App\Services\Leave\LeaveApproverResolver;
use App\Services\Leave\LeaveListService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class LeaveListPaginationTest extends TestCase
{
    private LeaveListService $service;

    private int $vlTypeId;

    private int $slTypeId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();

        $this->vlTypeId = (int) LeaveType::query()->create([
            'code' => 'VL',
            'type' => 'Vacation Leave',
        ])->id;
        $this->slTypeId = (int) LeaveType::query()->create([
            'code' => 'SL',
            'type' => 'Sick Leave',
        ])->id;

        $this->service = new LeaveListService(Mockery::mock(LeaveApproverResolver::class));
    }

    public function test_pages_only_the_employees_leaves_and_can_filter_by_type(): void
    {
        $this->seedLeave(8, $this->vlTypeId, '2026-01-02 08:00:00');
        $this->seedLeave(8, $this->slTypeId, '2026-02-02 08:00:00');
        $this->seedLeave(9, $this->vlTypeId, '2026-03-02 08:00:00');

        $all = $this->service->paginateForEmployee(8, null, 50);
        $vacation = $this->service->paginateForEmployee(8, null, 50, 'VL');

        $this->assertSame(2, $all->total());
        $this->assertSame([$this->vlTypeId], $vacation->getCollection()->pluck('leave_type_id')->all());
    }

    public function test_period_sort_orders_by_start_date_then_end_date(): void
    {
        $later = $this->seedLeave(8, $this->vlTypeId, '2026-01-02 08:00:00', '2026-08-01', '2026-08-02');
        $earlier = $this->seedLeave(8, $this->vlTypeId, '2026-06-02 08:00:00', '2026-03-01', '2026-03-02');
        $sameStart = $this->seedLeave(8, $this->vlTypeId, '2026-06-03 08:00:00', '2026-03-01', '2026-03-10');

        $page = $this->service->paginateForEmployee(8, null, 50, null, 'asc', 'period');
        $ids = $page->getCollection()->pluck('id')->all();

        $this->assertSame([$earlier->id, $sameStart->id, $later->id], $ids);
    }

    public function test_sorts_the_full_list_by_date_filed_before_paging(): void
    {
        $older = $this->seedLeave(8, $this->vlTypeId, '2026-01-02 08:00:00');
        $newer = $this->seedLeave(8, $this->vlTypeId, '2026-06-02 08:00:00');

        $newestFirst = $this->service->paginateForEmployee(8, null, 1, null, 'desc');
        $oldestFirst = $this->service->paginateForEmployee(8, null, 1, null, 'asc');

        $this->assertSame(2, $newestFirst->total());
        $this->assertSame($newer->id, $newestFirst->getCollection()->first()->id);
        $this->assertSame($older->id, $oldestFirst->getCollection()->first()->id);
    }

    private function seedLeave(
        int $empId,
        int $leaveTypeId,
        string $filedAt,
        string $startDate = '2026-06-01',
        string $endDate = '2026-06-01',
    ): LeaveInfo {
        $leave = LeaveInfo::query()->create([
            'emp_id' => $empId,
            'filed_by_emp_id' => $empId,
            'leave_type_id' => $leaveTypeId,
            'duration' => '1.00',
            'paid_days' => '1.00',
            'lwop_days' => '0.00',
            'day_type' => 'full',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'leave_reason' => 'test',
            'status' => LeaveStatus::Confirmed,
        ]);
        $leave->created_at = $filedAt;
        $leave->save();

        return $leave;
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('leave_info');
        Schema::dropIfExists('leave_type');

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
            $table->timestamps();
        });
    }
}
