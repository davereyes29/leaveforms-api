<?php

namespace App\Http\Controllers;

use App\Http\Requests\Leave\IndexQuarterlyLeaveUsageReportRequest;
use App\Http\Resources\QuarterlyLeaveUsageReportResource;
use App\Services\Leave\QuarterlyLeaveUsageReportService;

class AdminQuarterlyLeaveUsageReportController extends Controller
{
    public function __construct(
        private readonly QuarterlyLeaveUsageReportService $reportService,
    ) {}

    /**
     * GET /api/admin/reports/quarterly-leave-usage — VL days by month (admin only).
     *
     * Query: year=YYYY, quarter=1|2|3|4. Future quarters are rejected.
     */
    public function __invoke(IndexQuarterlyLeaveUsageReportRequest $request): QuarterlyLeaveUsageReportResource
    {
        $report = $this->reportService->forAdmin(
            $request->employee(),
            (int) $request->validated('year'),
            (int) $request->validated('quarter'),
        );

        return QuarterlyLeaveUsageReportResource::make($report);
    }
}
