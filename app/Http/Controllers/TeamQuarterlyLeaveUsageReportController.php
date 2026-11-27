<?php

namespace App\Http\Controllers;

use App\Http\Requests\Leave\IndexQuarterlyLeaveUsageReportRequest;
use App\Http\Resources\QuarterlyLeaveUsageReportResource;
use App\Services\Leave\QuarterlyLeaveUsageReportService;

class TeamQuarterlyLeaveUsageReportController extends Controller
{
    public function __construct(
        private readonly QuarterlyLeaveUsageReportService $reportService,
    ) {}

    /**
     * GET /api/team/reports/quarterly-leave-usage — VL days by month for the viewer's team.
     *
     * PIC: designated formspic groups. President: active P4 employees.
     * All-employee grant: every active employee.
     *
     * Query: year=YYYY, quarter=1|2|3|4. Future quarters are rejected.
     */
    public function show(IndexQuarterlyLeaveUsageReportRequest $request): QuarterlyLeaveUsageReportResource
    {
        $report = $this->reportService->forApprover(
            $request->employee(),
            (int) $request->validated('year'),
            (int) $request->validated('quarter'),
        );

        return QuarterlyLeaveUsageReportResource::make($report);
    }
}
