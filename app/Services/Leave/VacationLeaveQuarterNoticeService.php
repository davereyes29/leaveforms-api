<?php

namespace App\Services\Leave;

use App\Models\Leave\LeaveInfo;

/**
 * Emails admin and VL Exceed Recipient holders when a confirmed VL
 * reaches a memo day (10, 11, 12, …) or lands on a half-day warning
 * (9.5, 10.5, 11.5) without reaching the next whole day.
 */
class VacationLeaveQuarterNoticeService
{
    public function __construct(
        private readonly VacationLeaveQuarterUsageService $usageService,
        private readonly LeaveNotificationService $notificationService,
    ) {}

    public function onConfirmed(LeaveInfo $leave): void
    {
        $usage = $this->usageService->afterConfirmed($leave);

        foreach ($this->usageService->confirmedNotices($usage) as $notice) {
            $this->notificationService->notifyAdminOnQuarterlyVlExceeded($leave, $notice);
        }
    }
}
