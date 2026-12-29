<?php

use App\Models\Biometrics;
use App\Models\Devices;
use App\Services\DeviceCommandService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
            $table->boolean('for_attendance')->default(1);
            $table->boolean('is_hrbliz')->default(0);
            $table->boolean('receiver_by_default')->default(1);
            $table->timestamp('last_seen_at')->nullable();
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

    if (!Schema::hasTable('personal_informations')) {
        Schema::create('personal_informations', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('name_extension')->nullable();
            $table->timestamps();
        });
    }

    if (!Schema::hasTable('employee_profiles')) {
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('personal_information_id')->nullable();
            $table->string('employee_id')->nullable();
            $table->unsignedBigInteger('biometric_id')->nullable();
            $table->timestamps();
        });
    }

    Devices::query()->delete();
    Biometrics::query()->delete();
    DB::table('employee_profiles')->delete();
    DB::table('personal_informations')->delete();

    // Clear testing ADMS queue directory
    $queueDir = app(DeviceCommandService::class)->getBaseDirectory();
    if (is_dir($queueDir)) {
        foreach (glob($queueDir . DIRECTORY_SEPARATOR . '*') as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
});

test('employees biometric page renders successfully', function () {
    $this->get('/biometrics')
        ->assertStatus(200)
        ->assertSee('Employees biometric')
        ->assertSee('Remote Device Enrollment')
        ->assertSee('Register user biometrics');
});

test('data endpoint returns summary biometrics without heavy base64 templates', function () {
    $piId = DB::table('personal_informations')->insertGetId([
        'first_name' => 'Reenjay',
        'middle_name' => 'Magaan',
        'last_name' => 'CaimorActive',
    ]);

    DB::table('employee_profiles')->insert([
        'id' => 2,
        'personal_information_id' => $piId,
        'employee_id' => 'EMP-493',
        'biometric_id' => 493,
    ]);

    Biometrics::create([
        'biometric_id' => 493,
        'name' => 'CaimorActive, Reenjay Magaan',
        'privilege' => 1,
        'biometric' => json_encode([
            ['Finger_ID' => '3', 'Size' => '512', 'Valid' => '1', 'Template' => 'HEAVY_BASE64_DATA_BLOB'],
            ['Finger_ID' => '6', 'Size' => '480', 'Valid' => '1', 'Template' => 'ANOTHER_HEAVY_BLOB'],
        ]),
    ]);

    $response = $this->getJson('/biometrics/data')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('employees.0.biometric_id', 493)
        ->assertJsonPath('biometrics.0.biometric_id', 493)
        ->assertJsonPath('biometrics.0.privilege', 1);

    $summaryTemplates = $response->json('biometrics.0.biometric');
    expect($summaryTemplates)->toHaveCount(2)
        ->and($summaryTemplates[0])->toHaveKey('Finger_ID', '3')
        ->and($summaryTemplates[0])->not->toHaveKey('Template');
});

test('record endpoint returns full biometric templates on demand', function () {
    Biometrics::create([
        'biometric_id' => 493,
        'name' => 'CaimorActive, Reenjay Magaan',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '6', 'Size' => '512', 'Valid' => '1', 'Template' => 'FULL_BASE64_TEMPLATE_XYZ'],
        ]),
    ]);

    $response = $this->getJson('/biometrics/record/493')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.biometric_id', 493);

    expect($response->json('data.biometric'))->toContain('FULL_BASE64_TEMPLATE_XYZ');
});

test('register endpoint creates biometric record and queues DATA USER command', function () {
    Devices::create([
        'device_name' => 'REG-TERMINAL-1',
        'serial_number' => 'SN_REG_001',
        'ip_address' => '192.168.1.50',
        'is_active' => 1,
        'is_registration' => 1,
    ]);

    $this->postJson('/biometrics/register', [
        'biometric_id' => 777,
        'name' => 'Dela Cruz, Juan',
        'deviceName' => 'REG-TERMINAL-1',
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.biometric_id', 777)
        ->assertJsonPath('data.biometric', 'NOT_YET_REGISTERED');

    expect(Biometrics::where('biometric_id', 777)->exists())->toBeTrue();
});

test('start enrollment queues ENROLL_FP only to the target registration device', function () {
    Devices::create([
        'device_name' => 'REG-TERMINAL-1',
        'serial_number' => 'SN_REG_001',
        'ip_address' => '192.168.1.50',
        'is_active' => 1,
        'is_registration' => 1,
    ]);
    Devices::create([
        'device_name' => 'OP-TERMINAL-2',
        'serial_number' => 'SN_OP_002',
        'ip_address' => '192.168.1.51',
        'is_active' => 1,
        'is_registration' => 0,
    ]);

    $this->postJson('/biometrics/start-enrollment', [
        'biometric_id' => 493,
        'finger_id' => 6,
        'deviceName' => 'REG-TERMINAL-1',
        'name' => 'CaimorActive, Reenjay',
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.finger_id', 6)
        ->assertJsonPath('data.device_name', 'REG-TERMINAL-1');

    $cmdService = app(DeviceCommandService::class);
    $regCmds = $cmdService->getPendingCommands('SN_REG_001');
    $opCmds = $cmdService->getPendingCommands('SN_OP_002');

    $regCmdStrings = array_column($regCmds, 'command');
    $opCmdStrings = array_column($opCmds, 'command');

    expect(implode("\n", $regCmdStrings))->toContain('ENROLL_FP PIN=493')
        ->and(implode("\n", $opCmdStrings))->not->toContain('ENROLL_FP');
});

test('set super admin and delete single finger template update database accurately', function () {
    Biometrics::create([
        'biometric_id' => 493,
        'name' => 'CaimorActive, Reenjay',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '3', 'Size' => '512', 'Valid' => '1', 'Template' => 'TMPL_3'],
            ['Finger_ID' => '6', 'Size' => '512', 'Valid' => '1', 'Template' => 'TMPL_6'],
        ]),
    ]);

    // Set Super Admin
    $this->postJson('/biometrics/set-super-admin', [
        'biometricIDs' => [493],
        'unset' => 0,
    ])->assertOk();
    expect(Biometrics::where('biometric_id', 493)->value('privilege'))->toBe(1);

    // Unset Super Admin
    $this->postJson('/biometrics/set-super-admin', [
        'biometricIDs' => [493],
        'unset' => 1,
    ])->assertOk();
    expect(Biometrics::where('biometric_id', 493)->value('privilege'))->toBe(0);

    // Delete finger #3 only (finger #6 remains)
    $this->postJson('/biometrics/delete-finger', [
        'biometric_id' => 493,
        'finger_id' => 3,
    ])->assertOk();

    $remaining = json_decode(Biometrics::where('biometric_id', 493)->value('biometric'), true);
    expect($remaining)->toHaveCount(1)
        ->and($remaining[0]['Finger_ID'])->toBe('6');

    // Delete last finger #6 -> becomes NOT_YET_REGISTERED
    $this->postJson('/biometrics/delete-finger', [
        'biometric_id' => 493,
        'finger_id' => 6,
    ])->assertOk();

    expect(Biometrics::where('biometric_id', 493)->value('biometric'))->toBe('NOT_YET_REGISTERED');
});

test('hrbliz_biometric_id can be set on register, returned in data, modified, and cleared', function () {
    Devices::create([
        'device_name' => 'REG-TERMINAL-1',
        'serial_number' => 'SN_REG_001',
        'ip_address' => '192.168.1.50',
        'is_active' => 1,
        'is_registration' => 1,
    ]);

    $this->postJson('/biometrics/register', [
        'biometric_id' => 888,
        'hrbliz_biometric_id' => 4017,
        'name' => 'Santos, Maria',
        'deviceName' => 'REG-TERMINAL-1',
    ])
        ->assertOk()
        ->assertJsonPath('data.hrbliz_biometric_id', 4017);

    $this->getJson('/biometrics/data')
        ->assertOk()
        ->assertJsonPath('biometrics.0.hrbliz_biometric_id', 4017);

    // Modify HRBLIZ ID
    $this->postJson('/biometrics/hrbliz/update', [
        'biometric_id' => 888,
        'hrbliz_biometric_id' => 5022,
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('hrbliz_biometric_id', 5022);

    expect(Biometrics::where('biometric_id', 888)->value('hrbliz_biometric_id'))->toBe(5022);

    // Clear HRBLIZ ID
    $this->postJson('/biometrics/hrbliz/update', [
        'biometric_id' => 888,
        'hrbliz_biometric_id' => null,
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('hrbliz_biometric_id', null);

    expect(Biometrics::where('biometric_id', 888)->value('hrbliz_biometric_id'))->toBeNull();
});

test('pull-registering succeeds cleanly when finger is already synced via ADMS without 500 timeout', function () {
    Devices::create([
        'device_name' => 'REG-TERMINAL-1',
        'serial_number' => 'SN_REG_001',
        'ip_address' => '192.168.1.50',
        'is_active' => 1,
        'is_registration' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create([
        'biometric_id' => 493,
        'name' => 'CaimorActive, Reenjay',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '6', 'Size' => '512', 'Valid' => '1', 'Template' => 'ADMS_SYNCED_TEMPLATE'],
        ]),
    ]);

    $this->postJson('/biometrics/pull-registering', [
        'biometricIDs' => [493],
        'deviceName' => 'REG-TERMINAL-1',
        'finger_id' => 6,
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('stats.successful_fetches', 1);
});

test('pull-registering directly enforces 24/7 access and queues ADMS sync across all receiver devices like --fix --force', function () {
    Devices::create([
        'device_name' => 'REG-TERMINAL-1',
        'serial_number' => 'SN_REG_001',
        'ip_address' => '192.168.1.50',
        'is_active' => 1,
        'is_registration' => 1,
        'receiver_by_default' => 1,
    ]);
    Devices::create([
        'device_name' => 'OP-TERMINAL-2',
        'serial_number' => 'SN_OP_002',
        'ip_address' => '192.168.1.51',
        'is_active' => 1,
        'is_registration' => 0,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create([
        'biometric_id' => 493,
        'name' => 'CaimorActive, Reenjay',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '6', 'Size' => '512', 'Valid' => '1', 'Template' => 'ADMS_SYNCED_TEMPLATE'],
        ]),
    ]);

    $this->postJson('/biometrics/pull-registering', [
        'biometricIDs' => [493],
        'deviceName' => 'REG-TERMINAL-1',
        'finger_id' => 6,
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('stats.successful_fetches', 1)
        ->assertJsonStructure([
            'sync_stats' => ['online_devices', 'fixed_devices', 'pushed_templates', 'cleaned_ghosts', 'adms_queued'],
        ]);

    $cmdService = app(DeviceCommandService::class);
    foreach (['SN_REG_001', 'SN_OP_002'] as $sn) {
        $cmds = array_column($cmdService->getAllCommands($sn), 'command');
        $joined = implode("\n", $cmds);
        expect($joined)->toContain("DATA USER PIN=493\tPIN2=493")
            ->and($joined)->toContain("Grp=1\tTZ=0000000000000000")
            ->and($joined)->toContain("DATA UPDATE fingertmp\tPIN=493\tFID=6");
    }
});

test('single standalone registration device pushing TZ=1 still receives Grp=1 TZ=0000000000000000 timezone fix', function () {
    Devices::create([
        'device_name' => 'SOLO-REG-TERMINAL',
        'serial_number' => 'SN_SOLO_REG',
        'ip_address' => '192.168.1.99',
        'is_active' => 1,
        'is_registration' => 1,
        'receiver_by_default' => 1,
    ]);

    $payload = "PIN=555\tName=Solo Test User\tPri=0\tPasswd=\tCard=0\tGrp=1\tTZ=1";

    $this->call(
        'POST',
        '/iclock/cdata?SN=SN_SOLO_REG&table=USER',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    )->assertStatus(200);

    $cmds = app(DeviceCommandService::class)->getAllCommands('SN_SOLO_REG');
    expect($cmds)->toHaveCount(1);
    expect($cmds[0]['command'])->toContain('DATA USER PIN=555');
    expect($cmds[0]['command'])->toContain("Grp=1\tTZ=0000000000000000");
});

test('registration terminal pushing enrolled fingerprint receives Grp=1 TZ=0000000000000000 user reinforcement', function () {
    Devices::create([
        'device_name' => 'REG-TERMINAL-1',
        'serial_number' => 'SN_REG_001',
        'ip_address' => '192.168.1.50',
        'is_active' => 1,
        'is_registration' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::withoutEvents(function () {
        Biometrics::create([
            'biometric_id' => 666,
            'name' => 'Newly Enrolled User',
            'privilege' => 0,
            'biometric' => 'NOT_YET_REGISTERED',
        ]);
    });

    $payload = "FP PIN=666\tFID=6\tSize=512\tValid=1\tTMP=NEW_ENROLLED_TEMPLATE_DATA";

    $this->call(
        'POST',
        '/iclock/cdata?SN=SN_REG_001',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    )->assertStatus(200);

    $cmds = app(DeviceCommandService::class)->getAllCommands('SN_REG_001');
    expect($cmds)->toHaveCount(1);
    expect($cmds[0]['command'])->toContain("DATA USER PIN=666\tPIN2=666");
    expect($cmds[0]['command'])->toContain("Grp=1\tTZ=0000000000000000");
});
