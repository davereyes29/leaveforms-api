<?php

namespace Tests\Unit;

use App\Services\Leave\LeaveDurationService;
use App\Services\Leave\VacationLeaveQuarterUsageService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VacationLeaveQuarterConfirmedNoticesTest extends TestCase
{
    private VacationLeaveQuarterUsageService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new VacationLeaveQuarterUsageService(new LeaveDurationService);
    }

    /**
     * @param  list<int>  $memoDays
     */
    #[DataProvider('transitions')]
    public function test_before_and_after_choose_warning_or_memo(
        string $before,
        string $added,
        ?string $notice,
        array $memoDays,
    ): void {
        $after = bcadd($before, $added, 2);
        $notices = $this->service->confirmedNotices($this->usage($after, $added));

        if ($notice === null) {
            $this->assertSame([], $notices);

            return;
        }

        $this->assertCount(1, $notices);
        $this->assertSame($notice, $notices[0]['notice']);
        $this->assertSame($before, $notices[0]['before']);
        $this->assertSame($after, $notices[0]['after']);
        $this->assertSame($memoDays, $notices[0]['memo_days']);
    }

    public function test_a_quarter_this_leave_did_not_touch_is_ignored(): void
    {
        $notices = $this->service->confirmedNotices([
            'applicable' => true,
            'cap' => '9.00',
            'quarters' => [
                $this->slice('2026-Q3', '9.50', '0.00'),
                $this->slice('2026-Q4', '9.50', '0.50'),
            ],
        ]);

        $this->assertCount(1, $notices);
        $this->assertSame('2026-Q4', $notices[0]['quarter']);
        $this->assertSame('warning', $notices[0]['notice']);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: ?string, 3: list<int>}>
     */
    public static function transitions(): array
    {
        return [
            '9 plus half day is a warning' => ['9.00', '0.50', 'warning', []],
            '10 plus half day is a warning' => ['10.00', '0.50', 'warning', []],
            '11 plus half day is a warning' => ['11.00', '0.50', 'warning', []],
            '9.5 plus half day is a memo for day 10' => ['9.50', '0.50', 'memo', [10]],
            '9.5 plus one day is a memo for day 10' => ['9.50', '1.00', 'memo', [10]],
            '10.5 plus half day is a memo for day 11' => ['10.50', '0.50', 'memo', [11]],
            '9 plus one day is a memo for day 10' => ['9.00', '1.00', 'memo', [10]],
            '10 plus one day is a memo for day 11' => ['10.00', '1.00', 'memo', [11]],
            '9.5 plus two days covers day 10 and day 11' => ['9.50', '2.00', 'memo', [10, 11]],
            'exactly 9 sends nothing' => ['8.00', '1.00', null, []],
            'under 9 sends nothing' => ['8.00', '0.50', null, []],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function usage(string $taken, string $added): array
    {
        return [
            'applicable' => true,
            'cap' => '9.00',
            'quarters' => [
                $this->slice('2026-Q4', $taken, $added),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function slice(string $quarter, string $taken, string $added): array
    {
        return [
            'quarter' => $quarter,
            'period' => ['start_date' => '2026-10-01', 'end_date' => '2026-12-31'],
            'taken' => $taken,
            'this_request' => $added,
            'projected' => $taken,
            'cap' => '9.00',
            'level' => bccomp($taken, '9.00', 2) === 1 ? 'exceeded' : 'at_cap',
        ];
    }
}
