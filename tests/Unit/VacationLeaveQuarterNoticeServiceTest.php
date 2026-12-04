<?php

namespace Tests\Unit;

use App\Enums\Leave\DayType;
use App\Models\Leave\LeaveInfo;
use App\Models\Leave\LeaveType;
use App\Services\Leave\LeaveNotificationService;
use App\Services\Leave\VacationLeaveQuarterNoticeService;
use App\Services\Leave\VacationLeaveQuarterUsageService;
use Mockery;
use Tests\TestCase;

class VacationLeaveQuarterNoticeServiceTest extends TestCase
{
    public function test_confirm_sends_one_mail_per_qualifying_quarter(): void
    {
        $leave = $this->leave();
        $usage = ['applicable' => true];
        $warning = ['notice' => 'warning', 'quarter' => '2026-Q4'];
        $memo = ['notice' => 'memo', 'quarter' => '2026-Q4', 'memo_days' => [10]];

        $usageService = Mockery::mock(VacationLeaveQuarterUsageService::class);
        $usageService->shouldReceive('afterConfirmed')->once()->with($leave)->andReturn($usage);
        $usageService->shouldReceive('confirmedNotices')->once()->with($usage)->andReturn([$warning, $memo]);

        $notifications = Mockery::mock(LeaveNotificationService::class);
        $notifications->shouldReceive('notifyAdminOnQuarterlyVlExceeded')->once()->with($leave, $warning);
        $notifications->shouldReceive('notifyAdminOnQuarterlyVlExceeded')->once()->with($leave, $memo);

        $service = new VacationLeaveQuarterNoticeService($usageService, $notifications);
        $service->onConfirmed($leave);
    }

    public function test_confirm_skips_when_the_approval_needs_no_notice(): void
    {
        $leave = $this->leave();
        $usage = ['applicable' => true];

        $usageService = Mockery::mock(VacationLeaveQuarterUsageService::class);
        $usageService->shouldReceive('afterConfirmed')->once()->with($leave)->andReturn($usage);
        $usageService->shouldReceive('confirmedNotices')->once()->with($usage)->andReturn([]);

        $notifications = Mockery::mock(LeaveNotificationService::class);
        $notifications->shouldNotReceive('notifyAdminOnQuarterlyVlExceeded');

        $service = new VacationLeaveQuarterNoticeService($usageService, $notifications);
        $service->onConfirmed($leave);
    }

    private function leave(): LeaveInfo
    {
        $leave = new LeaveInfo([
            'emp_id' => 801,
            'day_type' => DayType::Full,
            'duration' => '0.50',
            'start_date' => '2026-09-29',
            'end_date' => '2026-09-29',
        ]);
        $leave->setRelation('leaveType', new LeaveType(['code' => 'VL', 'type' => 'Vacation Leave']));

        return $leave;
    }
}
