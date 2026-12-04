<?php

namespace Tests\Unit;

use App\Models\Kdtph\Employee;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeActiveStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['kdtphdb_new', 'kdtphdb'] as $connection) {
            config(["database.connections.{$connection}" => config('database.connections.sqlite')]);
            DB::purge($connection);
            DB::connection($connection)->setPdo(DB::connection()->getPdo());
        }

        Schema::dropIfExists('emp_prof');
        Schema::dropIfExists('employee_list');

        Schema::create('employee_list', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('firstname');
            $table->string('surname');
            $table->unsignedTinyInteger('emp_status')->default(1);
        });

        Schema::create('emp_prof', function (Blueprint $table): void {
            $table->increments('fldID');
            $table->unsignedBigInteger('fldEmployeeNum');
            $table->unsignedTinyInteger('fldActive')->default(1);
        });

        Employee::query()->insert([
            ['id' => 1, 'firstname' => 'Ada', 'surname' => 'Active', 'emp_status' => 1],
            ['id' => 2, 'firstname' => 'Andrea', 'surname' => 'ProfileOff', 'emp_status' => 1],
            ['id' => 3, 'firstname' => 'Inez', 'surname' => 'ListOff', 'emp_status' => 0],
            ['id' => 4, 'firstname' => 'No', 'surname' => 'Profile', 'emp_status' => 1],
        ]);

        DB::table('emp_prof')->insert([
            ['fldEmployeeNum' => 1, 'fldActive' => 1],
            ['fldEmployeeNum' => 2, 'fldActive' => 0],
            ['fldEmployeeNum' => 3, 'fldActive' => 1],
        ]);
    }

    public function test_either_database_marking_inactive_excludes_the_employee(): void
    {
        $this->assertTrue(Employee::query()->findOrFail(1)->isActive());
        $this->assertFalse(Employee::query()->findOrFail(2)->isActive());
        $this->assertFalse(Employee::query()->findOrFail(3)->isActive());
        $this->assertTrue(Employee::query()->findOrFail(4)->isActive());

        $loaded = Employee::query()->with('empProf')->findOrFail(2);
        $this->assertFalse($loaded->isActive());

        $ids = Employee::query()
            ->whereActive()
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $this->assertSame([1, 4], $ids);
    }
}
