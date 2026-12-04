<?php

namespace App\Services\Leave;

use App\Enums\Leave\LeaveStatus;
use App\Models\Kdtph\Employee;
use App\Models\Leave\LeaveInfo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only queries for leave request lists and detail.
 */
class LeaveListService
{
    /**
     * Relations needed for LeaveResource (detail / mutation responses).
     *
     * @var list<string>
     */
    public const DETAIL_RELATIONS = [
        'leaveType',
        'approvalRequirements.history',
        'attachments',
        'conversion.fromLeaveType',
        'conversion.toLeaveType',
        'conversion.attachments',
    ];

    public function __construct(
        private readonly LeaveApproverResolver $approverResolver,
    ) {}

    public function paginateForEmployee(
        int $empId,
        ?LeaveStatus $status = null,
        int $perPage = 15,
        ?string $code = null,
        string $sort = 'desc',
        string $sortBy = 'filed',
    ): LengthAwarePaginator {
        $query = LeaveInfo::query()
            ->with('leaveType')
            ->where('emp_id', $empId)
            ->when($status !== null, fn ($query) => $query->where('status', $status->value))
            ->when($code !== null && $code !== '', function (Builder $query) use ($code): void {
                $query->whereHas('leaveType', function (Builder $type) use ($code): void {
                    $type->where('code', $code);
                });
            });

        $this->applyListSort($query, $sort, $sortBy);

        return $query->paginate($perPage);
    }

    /**
     * @param  Builder<LeaveInfo>  $query
     */
    private function applyListSort(Builder $query, string $sort, string $sortBy): void
    {
        $direction = $sort === 'asc' ? 'asc' : 'desc';

        if ($sortBy === 'period') {
            $query->orderBy('start_date', $direction)
                ->orderBy('end_date', $direction)
                ->orderBy('id', $direction);

            return;
        }

        $query->orderBy('created_at', $direction)
            ->orderBy('id', $direction);
    }

    /**
     * Load a leave for GET /api/leaves/{leave} after access check.
     *
     * @throws AuthorizationException
     */
    public function detailForViewer(LeaveInfo $leave, Employee $viewer): LeaveInfo
    {
        if (! $this->canView($leave, $viewer)) {
            throw new AuthorizationException('You are not allowed to view this leave request.');
        }

        $leave->load(self::DETAIL_RELATIONS);

        return $leave;
    }

    public function canView(LeaveInfo $leave, Employee $viewer): bool
    {
        $viewerId = (int) $viewer->id;

        if ($viewerId === (int) $leave->emp_id || $viewerId === (int) $leave->filed_by_emp_id) {
            return true;
        }

        $context = $this->approverResolver->contextFor($viewerId);

        if ($context->isAdmin) {
            return true;
        }

        if ($context->isPresident && $this->isP4Employee((int) $leave->emp_id)) {
            return true;
        }

        $filerGroup = $this->approverResolver->filerGroupAbbreviation($leave->emp_id);

        // Same PIC coverage as GET /approvals (any status).
        if ($filerGroup !== null && in_array($filerGroup, $context->groupCodes, true)) {
            return true;
        }

        $leave->loadMissing('approvalRequirements.history');

        foreach ($leave->approvalRequirements as $requirement) {
            if ($requirement->history !== null
                && (int) $requirement->history->approver_emp_id === $viewerId) {
                return true;
            }
        }

        if ($leave->status !== LeaveStatus::PendingApproval) {
            return false;
        }

        foreach ($leave->approvalRequirements as $requirement) {
            if ($this->approverResolver->canActOnRequirement($context, $requirement, $filerGroup)) {
                return true;
            }
        }

        return false;
    }

    private function isP4Employee(int $empId): bool
    {
        return $this->approverResolver->contextFor($empId)->approvalLevel === 4;
    }
}
