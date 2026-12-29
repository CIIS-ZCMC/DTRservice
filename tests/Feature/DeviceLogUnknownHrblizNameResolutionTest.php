<?php

use App\Http\Controllers\DeviceLogAlertController;
use App\Models\Biometrics;
use App\Models\DeviceLogs;
use App\Models\DeviceLogsHrbliz;
use App\Models\Devices;
use App\Models\EmployeeProfile;
use App\Models\PersonalInformation;
use App\Repositories\LogsRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (!Schema::hasTable('devices')) {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_name')->nullable();
            $table->string('device_id')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('ip_address')->nullable();
            $table->integer('com_key')->default(0);
            $table->integer('soap_port')->default(80);
            $table->integer('udp_port')->default(4370);
            $table->boolean('is_active')->default(1);
            $table->boolean('is_registration')->default(0);
            $table->boolean('for_attendance')->default(0);
            $table->boolean('is_hrbliz')->default(0);
            $table->boolean('receiver_by_default')->default(1);
            $table->string('fp_version')->default('v10')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_cleared_at')->nullable();
            $table->timestamps();
        });
    }

    if (!Schema::hasTable('biometrics')) {
        Schema::create('biometrics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('biometric_id')->unique();
            $table->unsignedBigInteger('hrbliz_biometric_id')->nullable();
            $table->string('name')->nullable();
            $table->integer('privilege')->default(0);
            $table->longText('biometric')->nullable();
            $table->longText('face')->nullable();
            $table->longText('biophoto')->nullable();
            $table->string('name_with_biometric')->nullable();
            $table->timestamps();
        });
    }

    if (!Schema::hasTable('employee_profiles')) {
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('biometric_id')->nullable();
            $table->unsignedBigInteger('personal_information_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });
    }

    if (!Schema::hasTable('personal_informations')) {
        Schema::create('personal_informations', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->timestamps();
        });
    }

    if (!Schema::hasTable('device_logs')) {
        Schema::create('device_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('biometric_id')->nullable();
            $table->string('name')->nullable();
            $table->string('dtr_date')->nullable();
            $table->string('date_time')->nullable();
            $table->string('status')->nullable();
            $table->boolean('is_Shifting')->default(0);
            $table->string('schedule')->nullable();
            $table->boolean('active')->default(1);
            $table->string('device_name')->nullable();
            $table->timestamps();
        });
    }

    if (!Schema::hasTable('device_logs_hrbliz')) {
        Schema::create('device_logs_hrbliz', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('biometric_id')->nullable();
            $table->string('name')->nullable();
            $table->string('dtr_date')->nullable();
            $table->string('date_time')->nullable();
            $table->string('status')->nullable();
            $table->boolean('is_Shifting')->default(0);
            $table->string('schedule')->nullable();
            $table->boolean('active')->default(1);
            $table->string('device_name')->nullable();
            $table->timestamps();
        });
    }
});

it('resolves Unknown names in DeviceLogAlertController when biometric_id matches hrbliz_biometric_id', function () {
    $piId = \Illuminate\Support\Facades\DB::table('personal_informations')->insertGetId([
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
    ]);

    \Illuminate\Support\Facades\DB::table('employee_profiles')->insert([
        'biometric_id' => 101,
        'personal_information_id' => $piId,
    ]);

    Biometrics::withoutEvents(function () {
        Biometrics::create([
            'biometric_id' => 101,
            'hrbliz_biometric_id' => 4407,
            'name' => 'Juan Dela Cruz',
            'privilege' => 0,
        ]);

        Biometrics::create([
            'biometric_id' => 102,
            'hrbliz_biometric_id' => 4205,
            'name' => 'Maria Santos',
            'privilege' => 0,
        ]);
    });

    DeviceLogsHrbliz::create([
        'biometric_id' => '4407',
        'name' => 'Unknown',
        'dtr_date' => '2026-12-28',
        'date_time' => '2026-12-28 12:29:37',
        'status' => 0,
        'is_Shifting' => 0,
        'active' => 1,
        'device_name' => 'HRBLIZ - OPD',
    ]);

    DeviceLogs::create([
        'biometric_id' => '4205',
        'name' => 'Unknown',
        'dtr_date' => '2026-12-28',
        'date_time' => '2026-12-28 12:29:41',
        'status' => 0,
        'is_Shifting' => 0,
        'active' => 1,
        'device_name' => 'HRBLIZ - OPD',
    ]);

    $controller = app(DeviceLogAlertController::class);

    // 1. dateEntries
    $dateRes = $controller->dateEntries(Request::create('/logs/alert/date/2026-12-28', 'GET'), '2026-12-28');
    $dateData = $dateRes->getData(true);
    expect($dateData['total'])->toBe(2);
    expect($dateData['entries'][0]['name'])->toBe('Juan Dela Cruz');
    expect($dateData['entries'][1]['name'])->toBe('Maria Santos');

    // 2. advancedFilter
    $advReq = Request::create('/logs/alert/filter', 'GET', [
        'start_date' => '2026-12-28',
        'end_date' => '2026-12-28',
        'source' => 'db',
    ]);
    $advRes = $controller->advancedFilter($advReq);
    $advData = $advRes->getData(true);
    expect($advData['total'])->toBe(2);
    expect($advData['entries'][0]['name'])->toBe('Juan Dela Cruz');
    expect($advData['entries'][1]['name'])->toBe('Maria Santos');

    // 3. previewPrintLogs
    $previewReq = Request::create('/logs/alert/preview-print', 'POST', [
        'dates' => ['2026-12-28'],
    ]);
    $previewRes = $controller->previewPrintLogs($previewReq);
    $previewData = $previewRes->getData(true);
    expect($previewData['total'])->toBe(2);
    expect($previewData['entries'][0]['name'])->toBe('Juan Dela Cruz');
    expect($previewData['entries'][1]['name'])->toBe('Maria Santos');
});

it('resolves hrbliz_biometric_id and employee name in LogsRepository even if device is_hrbliz flag is false when device_name contains HRBLIZ', function () {
    Devices::create([
        'device_name' => 'HRBLIZ - OPD',
        'ip_address' => '192.168.9.250',
        'serial_number' => 'HRB_OPD_001',
        'is_active' => 1,
        'is_hrbliz' => 0, // Flag mistakenly left off, but name is HRBLIZ - OPD
    ]);

    Biometrics::withoutEvents(function () {
        Biometrics::create([
            'biometric_id' => 205,
            'hrbliz_biometric_id' => 6023,
            'name' => 'Pedro Reyes',
            'privilege' => 0,
        ]);
    });

    $repo = app(LogsRepository::class);
    $created = $repo->createLog([
        'biometric_id' => 6023,
        'dtr_date' => '2026-12-28',
        'dtr_time' => '12:30:06',
        'dtr_type' => 0,
        'ip_address' => '192.168.9.250',
        'device_name' => 'HRBLIZ - OPD',
    ]);

    expect($created)->toBeInstanceOf(DeviceLogsHrbliz::class);
    expect((int) $created->biometric_id)->toBe(205);
    expect($created->name)->toBe('Pedro Reyes');
});

it('backfills Unknown HRBLIZ logs to canonical biometric_id and employee name via logs:fix-hrbliz-unknown command', function () {
    Biometrics::withoutEvents(function () {
        Biometrics::create([
            'biometric_id' => 677,
            'hrbliz_biometric_id' => 5665,
            'name' => 'Cayaga, Ma. Clarissa Ramos,',
            'privilege' => 0,
        ]);
    });

    $hrbLog = DeviceLogsHrbliz::create([
        'biometric_id' => '5665',
        'name' => 'Unknown',
        'dtr_date' => '2026-12-28',
        'date_time' => '2026-12-28 12:47:20',
        'status' => 1,
        'is_Shifting' => 0,
        'active' => 1,
        'device_name' => 'HRBLIZ - OPD',
    ]);

    $stdLog = DeviceLogs::create([
        'biometric_id' => '5665',
        'name' => 'Unknown',
        'dtr_date' => '2026-12-28',
        'date_time' => '2026-12-28 17:00:00',
        'status' => 1,
        'is_Shifting' => 0,
        'active' => 1,
        'device_name' => 'HRBLIZ - OPD',
    ]);

    // Dry run should not modify records
    $this->artisan('logs:fix-hrbliz-unknown', ['--date' => '2026-12-28', '--dry-run' => true])
        ->assertSuccessful();

    expect($hrbLog->fresh()->biometric_id)->toBe(5665);
    expect($hrbLog->fresh()->name)->toBe('Unknown');

    // Real run should update both to canonical biometric_id 677 and real name
    $this->artisan('logs:fix-hrbliz-unknown', ['--date' => '2026-12-28'])
        ->assertSuccessful();

    expect((int) $hrbLog->fresh()->biometric_id)->toBe(677);
    expect($hrbLog->fresh()->name)->toBe('Cayaga, Ma. Clarissa Ramos,');

    expect((int) $stdLog->fresh()->biometric_id)->toBe(677);
    expect($stdLog->fresh()->name)->toBe('Cayaga, Ma. Clarissa Ramos,');
});
