<?php

namespace Tests\Unit;

use App\Enums\Leave\DayType;
use App\Mail\Leave\QuarterlyVlExceededMail;
use App\Models\Kdtph\Employee;
use App\Models\Leave\LeaveInfo;
use App\Models\Leave\LeaveType;
use App\Services\Kdtph\UserPermissionGate;
use App\Services\Leave\LeaveApproverRecipientService;
use App\Services\Leave\LeaveNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class QuarterlyVlExceededMailRecipientsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.kdtphdb' => config('database.connections.sqlite'),
            'database.connections.kdtphdb_new' => config('database.connections.sqlite'),
            'leave.notifications.enabled' => true,
            'leave.admin_emp_id' => 121,
            'leave.quarterly_vl_exceeded_permission_id' => 60,
        ]);

        DB::purge('kdtphdb');
        DB::purge('kdtphdb_new');
        DB::connection('kdtphdb')->setPdo(DB::connection()->getPdo());
        DB::connection('kdtphdb_new')->setPdo(DB::connection()->getPdo());

        Schema::dropIfExists('user_permissions');
        Schema::dropIfExists('emp_prof');
        Schema::dropIfExists('employee_list');

        Schema::create('user_permissions', function (Blueprint $table): void {
            $table->increments('userp_id');
            $table->unsignedInteger('permission_id');
            $table->unsignedInteger('fldEmployeeNum');
        });

        Schema::create('employee_list', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('firstname');
            $table->string('surname');
            $table->string('email')->nullable();
            $table->unsignedTinyInteger('emp_status')->default(1);
        });

        Schema::create('emp_prof', function (Blueprint $table): void {
            $table->increments('fldID');
            $table->unsignedBigInteger('fldEmployeeNum');
            $table->unsignedTinyInteger('fldActive')->default(1);
        });

        DB::table('employee_list')->insert([
            ['id' => 121, 'firstname' => 'Arlene', 'surname' => 'Derigay', 'email' => 'admin@example.com', 'emp_status' => 1],
            ['id' => 10, 'firstname' => 'Erwin', 'surname' => 'Tan', 'email' => 'erwin@example.com', 'emp_status' => 1],
            ['id' => 101, 'firstname' => 'Sharon', 'surname' => 'Soriano', 'email' => 'sharon@example.com', 'emp_status' => 1],
            ['id' => 77, 'firstname' => 'Inactive', 'surname' => 'Holder', 'email' => 'inactive@example.com', 'emp_status' => 0],
            ['id' => 78, 'firstname' => 'Blank', 'surname' => 'Email', 'email' => '', 'emp_status' => 1],
            ['id' => 518, 'firstname' => 'Dave', 'surname' => 'Reyes', 'email' => 'dave@example.com', 'emp_status' => 1],
        ]);

        DB::table('user_permissions')->insert([
            ['permission_id' => 60, 'fldEmployeeNum' => 121],
            ['permission_id' => 60, 'fldEmployeeNum' => 10],
            ['permission_id' => 60, 'fldEmployeeNum' => 101],
            ['permission_id' => 60, 'fldEmployeeNum' => 77],
            ['permission_id' => 60, 'fldEmployeeNum' => 78],
        ]);
    }

    public function test_to_includes_admin_and_permission_holders_and_cc_drops_anyone_already_on_to(): void
    {
        $erwin = new Employee([
            'firstname' => 'Erwin',
            'surname' => 'Tan',
            'email' => 'erwin@example.com',
            'emp_status' => 1,
        ]);
        $erwin->id = 10;

        $becina = new Employee([
            'firstname' => 'Artemio',
            'surname' => 'Becina',
            'email' => 'becina@example.com',
            'emp_status' => 1,
        ]);
        $becina->id = 134;

        $recipients = Mockery::mock(LeaveApproverRecipientService::class);
        $recipients->shouldReceive('designatedManagersForEmployee')
            ->once()
            ->with(518)
            ->andReturn(collect([$erwin, $becina]));

        $leave = new LeaveInfo([
            'emp_id' => 518,
            'duration' => '2.00',
            'day_type' => DayType::Full,
            'start_date' => '2026-11-02',
            'end_date' => '2026-11-03',
        ]);
        $leave->id = 1;
        $leave->setRelation('leaveType', new LeaveType(['code' => 'VL', 'type' => 'Vacation Leave']));

        Mail::fake();

        $service = new LeaveNotificationService($recipients, new UserPermissionGate);
        $service->notifyAdminOnQuarterlyVlExceeded($leave, [
            'quarter' => '2026-Q4',
            'taken' => '10.00',
            'cap' => '9.00',
            'level' => 'exceeded',
        ]);

        Mail::assertSent(QuarterlyVlExceededMail::class, function (QuarterlyVlExceededMail $mail): bool {
            return $mail->hasTo('admin@example.com')
                && $mail->hasTo('erwin@example.com')
                && $mail->hasTo('sharon@example.com')
                && ! $mail->hasTo('inactive@example.com')
                && ! $mail->hasTo('dave@example.com')
                && $mail->hasCc('becina@example.com')
                && ! $mail->hasCc('erwin@example.com');
        });
    }

    public function test_nothing_is_sent_when_no_to_recipient_has_an_email(): void
    {
        config([
            'leave.admin_emp_id' => 0,
            'leave.quarterly_vl_exceeded_permission_id' => null,
        ]);

        $recipients = Mockery::mock(LeaveApproverRecipientService::class);
        $recipients->shouldNotReceive('designatedManagersForEmployee');

        $leave = new LeaveInfo([
            'emp_id' => 518,
            'duration' => '2.00',
            'day_type' => DayType::Full,
            'start_date' => '2026-11-02',
            'end_date' => '2026-11-03',
        ]);
        $leave->id = 1;
        $leave->setRelation('leaveType', new LeaveType(['code' => 'VL', 'type' => 'Vacation Leave']));

        Mail::fake();

        $service = new LeaveNotificationService($recipients, new UserPermissionGate);
        $service->notifyAdminOnQuarterlyVlExceeded($leave, [
            'quarter' => '2026-Q4',
            'taken' => '10.00',
            'cap' => '9.00',
            'level' => 'exceeded',
        ]);

        Mail::assertNothingSent();
    }
}
