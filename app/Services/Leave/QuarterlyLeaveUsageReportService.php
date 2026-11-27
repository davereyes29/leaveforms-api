<?php

namespace App\Services\Leave;

use App\Enums\Leave\DayType;
use App\Models\Kdtph\Employee;
use App\Models\Leave\LeaveInfo;
use App\Models\Leave\LeaveType;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Quarterly vacation-leave usage for the Leave Summary Report.
 *
 * Counts the same days as VacationLeaveQuarterUsageService: confirmed and
 * pending_conversion VL workdays, including half days. Converted, pending,
 * rejected, and cancelled leave is omitted. Sick leave and other types are
 * omitted. Each employee in the monthly-report scope is listed, including
 * employees with no vacation leave in the quarter.
 *
 * Every month of the selected quarter is returned, including later months
 * whose dates have not arrived. A quarter that has not started is rejected.
 */
class QuarterlyLeaveUsageReportService
{
    public function __construct(
        private readonly MonthlyAttendanceReportService $attendance,
        private readonly LeaveApproverResolver $approverResolver,
        private readonly LeaveDurationService $durationService,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function forAdmin(Employee $admin, int $year, int $quarter): array
    {
        if (! $this->approverResolver->contextFor((int) $admin->id)->isAdmin) {
            throw new AuthorizationException('Only admin can view the quarterly leave usage report.');
        }

        return $this->assemble($this->attendance->allActiveEmployees(null), $year, $quarter);
    }

    /**
     * Same roster as the team monthly attendance report: PIC groups, every
     * active P4 for the president, or every active employee for the grant.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function forApprover(Employee $approver, int $year, int $quarter): array
    {
        return $this->assemble(
            $this->attendance->employeesForApprover($approver, null),
            $year,
            $quarter,
        );
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function assemble(Collection $employees, int $year, int $quarter): array
    {
        $this->assertQuarterStarted($year, $quarter);

        [$start, $end, $months] = $this->quarterBounds($year, $quarter);
        $empIds = $employees
            ->map(fn (Employee $employee): int => (int) $employee->id)
            ->all();
        $vlTypeId = LeaveType::query()->where('code', 'VL')->value('id');
        $vlTypeId = $vlTypeId === null ? null : (int) $vlTypeId;
        $leaves = $vlTypeId === null
            ? collect()
            : $this->leavesForQuarter($empIds, $vlTypeId, $start, $end);
        $entriesByEmployee = $this->entriesByEmployee($leaves, $year, $months);

        $rows = [];

        foreach ($employees as $employee) {
            $empId = (int) $employee->id;
            $monthPayload = [];

            foreach ($months as $month) {
                $entries = $entriesByEmployee[$empId][$month] ?? [];
                $days = '0.00';

                foreach ($entries as $entry) {
                    $days = bcadd($days, $entry['days'], 2);
                }

                $monthPayload[] = [
                    'month' => $month,
                    'days' => $days,
                    'dates' => $entries,
                ];
            }

            $rows[] = [
                'employee' => $this->employeePayload($employee),
                'months' => $monthPayload,
            ];
        }

        $tz = $this->timezone();

        return [
            'year' => $year,
            'quarter' => $quarter,
            'period' => [
                'start_date' => $start,
                'end_date' => $end,
            ],
            'cap_days' => $this->cap(),
            'available_years' => $this->availableYears($empIds, $vlTypeId, (int) CarbonImmutable::now($tz)->year),
            'generated_at' => Carbon::now()->toIso8601String(),
            'employee_count' => count($rows),
            'rows' => $rows,
        ];
    }

    /**
     * @throws ValidationException
     */
    private function assertQuarterStarted(int $year, int $quarter): void
    {
        $tz = $this->timezone();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $startMonth = (($quarter - 1) * 3) + 1;
        $start = CarbonImmutable::create($year, $startMonth, 1, 0, 0, 0, $tz);

        if ($start === null || $start->startOfDay()->gt($today)) {
            throw ValidationException::withMessages([
                'quarter' => ['This quarter has not started.'],
            ]);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: list<int>}
     */
    private function quarterBounds(int $year, int $quarter): array
    {
        $startMonth = (($quarter - 1) * 3) + 1;
        $start = CarbonImmutable::create($year, $startMonth, 1)->startOfDay();
        $end = $start->addMonthsNoOverflow(2)->endOfMonth()->startOfDay();

        return [
            $start->toDateString(),
            $end->toDateString(),
            [$startMonth, $startMonth + 1, $startMonth + 2],
        ];
    }

    /**
     * @param  list<int>  $empIds
     * @return Collection<int, LeaveInfo>
     */
    private function leavesForQuarter(array $empIds, int $vlTypeId, string $start, string $end): Collection
    {
        if ($empIds === []) {
            return collect();
        }

        return LeaveInfo::query()
            ->whereIn('emp_id', $empIds)
            ->where('leave_type_id', $vlTypeId)
            ->whereIn('status', VacationLeaveQuarterUsageService::TAKEN_STATUSES)
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, LeaveInfo>  $leaves
     * @param  list<int>  $months
     * @return array<int, array<int, list<array{date: string, days: string, half: string|null}>>>
     */
    private function entriesByEmployee(Collection $leaves, int $year, array $months): array
    {
        if ($leaves->isEmpty()) {
            return [];
        }

        $holidayFrom = CarbonImmutable::create($year, $months[0], 1)->startOfDay()->toDateString();
        $holidayTo = CarbonImmutable::create($year, $months[2], 1)->endOfMonth()->startOfDay()->toDateString();

        foreach ($leaves as $leave) {
            $leaveStart = $leave->start_date->toDateString();
            $leaveEnd = $leave->end_date->toDateString();
            $holidayFrom = $leaveStart < $holidayFrom ? $leaveStart : $holidayFrom;
            $holidayTo = $leaveEnd > $holidayTo ? $leaveEnd : $holidayTo;
        }

        $holidayDates = $this->durationService->holidayDatesBetween($holidayFrom, $holidayTo);
        $byEmployee = [];

        foreach ($leaves as $leave) {
            $empId = (int) $leave->emp_id;

            foreach ($months as $month) {
                $clipFrom = CarbonImmutable::create($year, $month, 1)->startOfDay()->toDateString();
                $clipTo = CarbonImmutable::create($year, $month, 1)->endOfMonth()->startOfDay()->toDateString();
                $entries = $this->entriesForLeave($leave, $clipFrom, $clipTo, $holidayDates);

                if ($entries === []) {
                    continue;
                }

                $byEmployee[$empId][$month] = array_merge($byEmployee[$empId][$month] ?? [], $entries);
            }
        }

        foreach ($byEmployee as $empId => $monthEntries) {
            foreach ($monthEntries as $month => $entries) {
                usort($entries, function (array $left, array $right): int {
                    $byDate = strcmp($left['date'], $right['date']);

                    if ($byDate !== 0) {
                        return $byDate;
                    }

                    return $this->halfRank($left['half']) <=> $this->halfRank($right['half']);
                });
                $byEmployee[$empId][$month] = $entries;
            }
        }

        return $byEmployee;
    }

    /**
     * @param  list<string>  $holidayDates
     * @return list<array{date: string, days: string, half: string|null}>
     */
    private function entriesForLeave(LeaveInfo $leave, string $clipFrom, string $clipTo, array $holidayDates): array
    {
        if ($leave->day_type !== DayType::Full) {
            $start = $leave->start_date->toDateString();

            if ($start < $clipFrom || $start > $clipTo) {
                return [];
            }

            if (! $this->durationService->isWorkday(Carbon::parse($start), $holidayDates)) {
                return [];
            }

            return [[
                'date' => $start,
                'days' => '0.50',
                'half' => $leave->day_type === DayType::HalfPm ? 'pm' : 'am',
            ]];
        }

        $workdays = $this->durationService->workdaysBetween(
            $leave->start_date->toDateString(),
            $leave->end_date->toDateString(),
            $clipFrom,
            $clipTo,
            $holidayDates,
        );

        return array_map(
            fn (string $date): array => [
                'date' => $date,
                'days' => '1.00',
                'half' => null,
            ],
            $workdays,
        );
    }

    /**
     * @param  list<int>  $empIds
     * @return list<int>
     */
    private function availableYears(array $empIds, ?int $vlTypeId, int $currentYear): array
    {
        $years = [$currentYear => true];

        if ($empIds !== [] && $vlTypeId !== null) {
            $rows = LeaveInfo::query()
                ->whereIn('emp_id', $empIds)
                ->where('leave_type_id', $vlTypeId)
                ->whereIn('status', VacationLeaveQuarterUsageService::TAKEN_STATUSES)
                ->get(['start_date', 'end_date']);

            foreach ($rows as $row) {
                foreach ([(int) $row->start_date->year, (int) $row->end_date->year] as $year) {
                    if ($year <= $currentYear) {
                        $years[$year] = true;
                    }
                }
            }
        }

        $list = array_map('intval', array_keys($years));
        rsort($list);

        return $list;
    }

    private function halfRank(?string $half): int
    {
        return match ($half) {
            'am' => 1,
            'pm' => 2,
            default => 0,
        };
    }

    /**
     * @return array{id: int, employee_number: string, name: string, group: ?array{id: int, abbreviation: string|null, name: string|null}}
     */
    private function employeePayload(Employee $employee): array
    {
        $group = $employee->group;

        return [
            'id' => (int) $employee->id,
            'employee_number' => (string) $employee->id,
            'name' => $employee->fullName(),
            'group' => $group === null ? null : [
                'id' => (int) $group->id,
                'abbreviation' => $group->abbreviation,
                'name' => $group->name,
            ],
        ];
    }

    private function cap(): string
    {
        return bcadd((string) config('leave.vacation_leave.quarterly_cap_days', '9.00'), '0', 2);
    }

    private function timezone(): string
    {
        return (string) config('leave.reminders.timezone', 'Asia/Manila');
    }
}
