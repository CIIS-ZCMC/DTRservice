<?php

use App\Repositories\DtrReportRepository;
use App\Models\Schedule;
use App\Models\TimeShifts;
use App\Models\ExternalSchedule;

uses(Tests\TestCase::class);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

beforeEach(function () {
    if (!Schema::hasTable('holidays')) {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->string('month_day')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }
    if (!Schema::hasTable('biometrics')) {
        Schema::create('biometrics', function (Blueprint $table) {
            $table->id();
            $table->integer('biometric_id')->nullable();
            $table->timestamps();
        });
    }
    if (!Schema::hasTable('employee_profiles')) {
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->integer('biometric_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }
    if (!Schema::hasTable('external_employees')) {
        Schema::create('external_employees', function (Blueprint $table) {
            $table->id();
            $table->integer('biometric_id')->nullable();
            $table->timestamps();
        });
    }
});

test('buildScheduleData correctly identifies 22:00 to 06:00 as cross midnight shift', function () {
    $repository = new DtrReportRepository();
    $reflection = new ReflectionClass(DtrReportRepository::class);
    $method = $reflection->getMethod('buildScheduleData');
    $method->setAccessible(true);

    $schedule = new Schedule(['date' => '2026-08-01']);
    $timeShift = new TimeShifts([
        'first_in' => '22:00:00',
        'first_out' => '06:00:00',
        'second_in' => null,
        'second_out' => null,
    ]);

    $result = $method->invoke($repository, $schedule, $timeShift);

    expect($result['is_cross_midnight'])->toBeTrue();
    expect($result['first_entry'])->toBe('22:00:00');
    expect($result['last_entry'])->toBe('06:00:00');
});

test('generateReport correctly marks next day as DAY OFF when prev day is 10pm-6am cross-midnight and next day has no schedule', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedOct15 = new ExternalSchedule([
        'dtr_date' => '2026-10-15',
        'first_in' => '22:00:00',
        'first_out' => '06:00:00',
        'second_in' => null,
        'second_out' => null,
        'is_shifting' => true,
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 1234,
            'name' => 'Test Employee',
        ],
        'records' => [
            [
                'date' => '2026-10-15',
                'schedule' => $schedOct15,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-10-15', 'date_time' => '2026-10-15 20:27:00'],
                ],
            ],
            [
                'date' => '2026-10-16',
                'schedule' => null,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-10-16', 'date_time' => '2026-10-16 06:13:00'],
                    ['dtr_date' => '2026-10-16', 'date_time' => '2026-10-16 06:13:20'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(1234, '2026-10-15', '2026-10-16');

    $records = $report['daily_records'];
    expect($records)->toHaveCount(2);

    // Oct 15
    expect($records[0]['dtr_date'])->toBe('2026-10-15');
    expect($records[0]['second_in'])->toBe('08:27 PM');

    // Oct 16 (Next day has no schedule, 2 punches in morning)
    expect($records[1]['dtr_date'])->toBe('2026-10-16');
    expect($records[1]['first_out'])->toBe('06:13 AM');
    expect($records[1]['first_in'])->toBe('DAY OFF');
    expect($records[1]['has_schedule'])->toBeEmpty();
    expect($records[1]['remarks'])->toBeNull();
});

test('generateReport correctly marks next day as DAY OFF even with 0 logs when prev day is cross-midnight', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedOct15 = new ExternalSchedule([
        'dtr_date' => '2026-10-15',
        'first_in' => '22:00:00',
        'first_out' => '06:00:00',
        'second_in' => null,
        'second_out' => null,
        'is_shifting' => true,
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 1234,
            'name' => 'Test Employee',
        ],
        'records' => [
            [
                'date' => '2026-10-15',
                'schedule' => $schedOct15,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-10-15', 'date_time' => '2026-10-15 20:27:00'],
                ],
            ],
            [
                'date' => '2026-10-16',
                'schedule' => null,
                'time_shift' => null,
                'device_logs' => [],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(1234, '2026-10-15', '2026-10-16');

    $records = $report['daily_records'];
    expect($records)->toHaveCount(2);

    expect($records[1]['dtr_date'])->toBe('2026-10-16');
    expect($records[1]['first_out'])->toBeNull();
    expect($records[1]['first_in'])->toBe('DAY OFF');
    expect($records[1]['has_schedule'])->toBeEmpty();
});

test('generateReport correctly matches today schedule when prev day is cross-midnight and today has duty schedule', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedOct15 = new ExternalSchedule([
        'dtr_date' => '2026-10-15',
        'first_in' => '22:00:00',
        'first_out' => '06:00:00',
        'second_in' => null,
        'second_out' => null,
        'is_shifting' => true,
    ]);

    $schedOct16 = new ExternalSchedule([
        'dtr_date' => '2026-10-16',
        'first_in' => '14:00:00',
        'first_out' => null,
        'second_in' => null,
        'second_out' => '22:00:00',
        'is_shifting' => true,
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 1234,
            'name' => 'Test Employee',
        ],
        'records' => [
            [
                'date' => '2026-10-15',
                'schedule' => $schedOct15,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-10-15', 'date_time' => '2026-10-15 20:27:00'],
                ],
            ],
            [
                'date' => '2026-10-16',
                'schedule' => $schedOct16,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-10-16', 'date_time' => '2026-10-16 06:13:00'],
                    ['dtr_date' => '2026-10-16', 'date_time' => '2026-10-16 13:55:00'],
                    ['dtr_date' => '2026-10-16', 'date_time' => '2026-10-16 22:05:00'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(1234, '2026-10-15', '2026-10-16');

    $records = $report['daily_records'];
    expect($records)->toHaveCount(2);

    // Oct 16: has schedule, so first_out gets the 6:13 AM out punch from Oct 15 night shift,
    // and today's schedule punches are matched (second_in / second_out)
    expect($records[1]['dtr_date'])->toBe('2026-10-16');
    expect($records[1]['first_out'])->toBe('06:13 AM');
    expect($records[1]['first_in'])->toBeNull();
    expect($records[1]['second_in'])->toBe('01:55 PM');
    expect($records[1]['second_out'])->toBe('10:05 PM');
    expect($records[1]['has_schedule'])->toHaveCount(1);
});

test('external employee: early AM arrival on split shift after 5PM-2AM cross-midnight is not stolen as cross-midnight checkout', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedDec03 = new ExternalSchedule([
        'dtr_date' => '2026-12-03',
        'first_in' => '17:00:00',
        'first_out' => '02:00:00',
        'second_in' => null,
        'second_out' => null,
        'is_shifting' => true,
    ]);

    $schedDec04 = new ExternalSchedule([
        'dtr_date' => '2026-12-04',
        'first_in' => '08:00:00',
        'first_out' => '12:00:00',
        'second_in' => '13:00:00',
        'second_out' => '17:00:00',
        'is_shifting' => false,
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 8500,
            'name' => 'External Partner',
        ],
        'records' => [
            [
                'date' => '2026-12-03',
                'schedule' => $schedDec03,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-12-03', 'date_time' => '2026-12-03 16:55:00'],
                ],
            ],
            [
                'date' => '2026-12-04',
                'schedule' => $schedDec04,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 07:10:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 07:10:15'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:15:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:15:10'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:51:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:52:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 17:02:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 17:02:15'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(8500, '2026-12-03', '2026-12-04');
    $records = $report['daily_records'];

    expect($records)->toHaveCount(2);
    expect($records[1]['dtr_date'])->toBe('2026-12-04');
    expect($records[1]['first_in'])->toBe('07:10 AM');
    expect($records[1]['first_out'])->toBe('12:15 PM');
    expect($records[1]['second_in'])->toBe('12:52 PM');
    expect($records[1]['second_out'])->toBe('05:02 PM');
    expect($records[1]['undertime'])->toBeNull();
    expect($records[1]['has_schedule'])->toHaveCount(1);
});

test('internal employee: early AM arrival on split shift after 5PM-2AM cross-midnight is not stolen as cross-midnight checkout', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedDec03 = new Schedule(['date' => '2026-12-03']);
    $shiftDec03 = new TimeShifts([
        'first_in' => '17:00:00',
        'first_out' => '02:00:00',
        'second_in' => null,
        'second_out' => null,
    ]);

    $schedDec04 = new Schedule(['date' => '2026-12-04']);
    $shiftDec04 = new TimeShifts([
        'first_in' => '08:00:00',
        'first_out' => '12:00:00',
        'second_in' => '13:00:00',
        'second_out' => '17:00:00',
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 1234,
            'name' => 'Internal Employee',
        ],
        'records' => [
            [
                'date' => '2026-12-03',
                'schedule' => $schedDec03,
                'time_shift' => $shiftDec03,
                'device_logs' => [
                    ['dtr_date' => '2026-12-03', 'date_time' => '2026-12-03 16:55:00'],
                ],
            ],
            [
                'date' => '2026-12-04',
                'schedule' => $schedDec04,
                'time_shift' => $shiftDec04,
                'device_logs' => [
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 07:10:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 07:10:15'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:15:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:15:10'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:51:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:52:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 17:02:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 17:02:15'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(1234, '2026-12-03', '2026-12-04');
    $records = $report['daily_records'];

    expect($records)->toHaveCount(2);
    expect($records[1]['dtr_date'])->toBe('2026-12-04');
    expect($records[1]['first_in'])->toBe('07:10 AM');
    expect($records[1]['first_out'])->toBe('12:15 PM');
    expect($records[1]['second_in'])->toBe('12:52 PM');
    expect($records[1]['second_out'])->toBe('05:02 PM');
    expect($records[1]['undertime'])->toBeNull();
    expect($records[1]['has_schedule'])->toHaveCount(1);
});

test('split shift following cross-midnight keeps today scheduled AM out when actual 2AM checkout log also exists', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedDec03 = new Schedule(['date' => '2026-12-03']);
    $shiftDec03 = new TimeShifts([
        'first_in' => '17:00:00',
        'first_out' => '02:00:00',
        'second_in' => null,
        'second_out' => null,
    ]);

    $schedDec04 = new Schedule(['date' => '2026-12-04']);
    $shiftDec04 = new TimeShifts([
        'first_in' => '08:00:00',
        'first_out' => '12:00:00',
        'second_in' => '13:00:00',
        'second_out' => '17:00:00',
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 1234,
            'name' => 'Internal Employee',
        ],
        'records' => [
            [
                'date' => '2026-12-03',
                'schedule' => $schedDec03,
                'time_shift' => $shiftDec03,
                'device_logs' => [
                    ['dtr_date' => '2026-12-03', 'date_time' => '2026-12-03 16:55:00'],
                ],
            ],
            [
                'date' => '2026-12-04',
                'schedule' => $schedDec04,
                'time_shift' => $shiftDec04,
                'device_logs' => [
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 02:05:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 07:10:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:15:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:52:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 17:02:00'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(1234, '2026-12-03', '2026-12-04');
    $records = $report['daily_records'];

    expect($records[1]['first_in'])->toBe('07:10 AM');
    expect($records[1]['first_out'])->toBe('12:15 PM');
    expect($records[1]['second_in'])->toBe('12:52 PM');
    expect($records[1]['second_out'])->toBe('05:02 PM');
    expect($records[1]['undertime'])->toBeNull();
});

test('cross-midnight checkout remaining in first_out does not trigger bogus early-out undertime on split shift', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedDec03 = new ExternalSchedule([
        'dtr_date' => '2026-12-03',
        'first_in' => '17:00:00',
        'first_out' => '02:00:00',
        'second_in' => null,
        'second_out' => null,
        'is_shifting' => true,
    ]);

    $schedDec04 = new ExternalSchedule([
        'dtr_date' => '2026-12-04',
        'first_in' => '08:00:00',
        'first_out' => '12:00:00',
        'second_in' => '13:00:00',
        'second_out' => '17:00:00',
        'is_shifting' => false,
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 8500,
            'name' => 'External Partner',
        ],
        'records' => [
            [
                'date' => '2026-12-03',
                'schedule' => $schedDec03,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-12-03', 'date_time' => '2026-12-03 16:55:00'],
                ],
            ],
            [
                'date' => '2026-12-04',
                'schedule' => $schedDec04,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 02:05:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 07:50:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 12:55:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 17:05:00'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(8500, '2026-12-03', '2026-12-04');
    $records = $report['daily_records'];

    expect($records[1]['first_in'])->toBe('07:50 AM');
    expect($records[1]['first_out'])->toBe('02:05 AM');
    expect($records[1]['second_in'])->toBe('12:55 PM');
    expect($records[1]['second_out'])->toBe('05:05 PM');
    expect($records[1]['undertime'])->toBeNull();
});

test('consecutive 5PM-2AM cross-midnight shifts preserve 2AM checkout and do not steal early PM check-in', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $schedDec02 = new ExternalSchedule([
        'dtr_date' => '2026-12-02',
        'first_in' => '17:00:00',
        'first_out' => '02:00:00',
        'second_in' => null,
        'second_out' => null,
        'is_shifting' => true,
    ]);

    $schedDec03 = new ExternalSchedule([
        'dtr_date' => '2026-12-03',
        'first_in' => '17:00:00',
        'first_out' => '02:00:00',
        'second_in' => null,
        'second_out' => null,
        'is_shifting' => true,
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 8500,
            'name' => 'External Partner',
        ],
        'records' => [
            [
                'date' => '2026-12-02',
                'schedule' => $schedDec02,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-12-02', 'date_time' => '2026-12-02 16:50:00'],
                ],
            ],
            [
                'date' => '2026-12-03',
                'schedule' => $schedDec03,
                'time_shift' => null,
                'device_logs' => [
                    ['dtr_date' => '2026-12-03', 'date_time' => '2026-12-03 02:05:00'],
                    ['dtr_date' => '2026-12-03', 'date_time' => '2026-12-03 16:55:00'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(8500, '2026-12-02', '2026-12-03');
    $records = $report['daily_records'];

    expect($records[1]['first_in'])->toBeNull();
    expect($records[1]['first_out'])->toBe('02:05 AM');
    expect($records[1]['second_in'])->toBe('04:55 PM');
    expect($records[1]['second_out'])->toBeNull();
    expect($records[1]['undertime'])->toBeNull();
});

test('internal employee: early arrival on 8AM-4PM shift after 10PM-6AM cross-midnight is not stolen', function () {
    $repository = Mockery::mock(DtrReportRepository::class)->makePartial();

    $sched1 = new Schedule(['date' => '2026-12-03']);
    $shift1 = new TimeShifts([
        'first_in' => '22:00:00',
        'first_out' => '06:00:00',
        'second_in' => null,
        'second_out' => null,
    ]);

    $sched2 = new Schedule(['date' => '2026-12-04']);
    $shift2 = new TimeShifts([
        'first_in' => '08:00:00',
        'first_out' => '16:00:00',
        'second_in' => null,
        'second_out' => null,
    ]);

    $mockData = [
        'employee' => [
            'biometric_id' => 1234,
            'name' => 'Internal Employee',
        ],
        'records' => [
            [
                'date' => '2026-12-03',
                'schedule' => $sched1,
                'time_shift' => $shift1,
                'device_logs' => [
                    ['dtr_date' => '2026-12-03', 'date_time' => '2026-12-03 21:55:00'],
                ],
            ],
            [
                'date' => '2026-12-04',
                'schedule' => $sched2,
                'time_shift' => $shift2,
                'device_logs' => [
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 07:30:00'],
                    ['dtr_date' => '2026-12-04', 'date_time' => '2026-12-04 16:05:00'],
                ],
            ],
        ],
    ];

    $repository->shouldReceive('getEmployeeDtrData')->andReturn($mockData);

    $report = $repository->generateReport(1234, '2026-12-03', '2026-12-04');
    $records = $report['daily_records'];

    expect($records[1]['first_in'])->toBe('07:30 AM');
    expect($records[1]['first_out'])->toBeNull();
    expect($records[1]['second_in'])->toBeNull();
    expect($records[1]['second_out'])->toBe('04:05 PM');
    expect($records[1]['undertime'])->toBeNull();
});


