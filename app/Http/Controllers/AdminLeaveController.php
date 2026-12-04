<?php

namespace App\Http\Controllers;

use App\Enums\Leave\LeaveStatus;
use App\Http\Requests\Leave\CancelLeaveRequest;
use App\Http\Requests\Leave\IndexAdminEmployeesRequest;
use App\Http\Requests\Leave\IndexAdminLeavesRequest;
use App\Http\Resources\AdminEmployeeRefResource;
use App\Http\Resources\DepartmentRefResource;
use App\Http\Resources\GroupRefResource;
use App\Http\Resources\LeaveResource;
use App\Http\Resources\PendingApprovalResource;
use App\Models\Leave\LeaveInfo;
use App\Services\Leave\AdminLeaveListService;
use App\Services\Leave\LeaveCancellationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminLeaveController extends Controller
{
    public function __construct(
        private readonly AdminLeaveListService $adminLeaveListService,
        private readonly LeaveCancellationService $cancellationService,
    ) {}

    /**
     * GET /api/admin/leaves — org-wide All Leave Requests (admin only).
     *
     * Optional query: ?q=alex&status=confirmed&code=VL&group_id=16&month=2026-06&sort=desc&sort_by=period&page=1&per_page=15
     */
    public function index(IndexAdminLeavesRequest $request): AnonymousResourceCollection
    {
        $groupId = $request->validated('group_id');
        $q = $request->validated('q');
        $month = $request->validated('month');

        $leaves = $this->adminLeaveListService->paginateForAdmin(
            $request->employee(),
            $request->enum('status', LeaveStatus::class),
            $request->validated('code'),
            $request->integer('per_page', 15),
            $request->validated('sort') ?? 'desc',
            $groupId !== null ? (int) $groupId : null,
            is_string($q) && $q !== '' ? $q : null,
            is_string($month) && $month !== '' ? $month : null,
            $request->validated('sort_by') === 'period' ? 'period' : 'filed',
        );

        return PendingApprovalResource::collection($leaves);
    }

    /**
     * POST /api/admin/leaves/{leave}/cancel — admin cancels a confirmed leave.
     */
    public function cancel(CancelLeaveRequest $request, LeaveInfo $leave): LeaveResource
    {
        $leave = $this->cancellationService->cancelConfirmedByAdmin(
            $leave,
            $request->employee(),
            $request->validated('cancellation_reason'),
        );

        return LeaveResource::make($leave);
    }

    /**
     * GET /api/admin/groups — org-wide group_list for admin filters.
     */
    public function groups(Request $request): AnonymousResourceCollection
    {
        $groups = $this->adminLeaveListService->groupsForAdmin($request->employee());

        return GroupRefResource::collection($groups);
    }

    /**
     * GET /api/admin/departments — org-wide department_list for admin filters.
     */
    public function departments(Request $request): AnonymousResourceCollection
    {
        $departments = $this->adminLeaveListService->departmentsForAdmin($request->employee());

        return DepartmentRefResource::collection($departments);
    }

    /**
     * GET /api/admin/employees — slim org-wide employee list for admin pickers.
     *
     * Optional query: ?group_id=16
     */
    public function employees(IndexAdminEmployeesRequest $request): AnonymousResourceCollection
    {
        $groupId = $request->validated('group_id');

        $employees = $this->adminLeaveListService->employeesForAdmin(
            $request->employee(),
            $groupId !== null ? (int) $groupId : null,
        );

        return AdminEmployeeRefResource::collection($employees);
    }
}
