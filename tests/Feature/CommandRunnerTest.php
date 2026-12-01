<?php

use App\Models\Biometrics;
use App\Models\Devices;
use Illuminate\Database\Schema\Blueprint;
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
            $table->boolean('receiver_by_default')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_cleared_at')->nullable();
            $table->timestamps();
        });
    } else {
        Schema::table('devices', function (Blueprint $table) {
            if (!Schema::hasColumn('devices', 'is_hrbliz')) {
                $table->boolean('is_hrbliz')->default(0);
            }
            if (!Schema::hasColumn('devices', 'receiver_by_default')) {
                $table->boolean('receiver_by_default')->nullable();
            }
            if (!Schema::hasColumn('devices', 'last_cleared_at')) {
                $table->timestamp('last_cleared_at')->nullable();
            }
        });
    }

    if (!Schema::hasTable('biometrics')) {
        Schema::create('biometrics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('biometric_id')->unique();
            $table->string('name')->nullable();
            $table->integer('privilege')->default(0);
            $table->longText('biometric')->nullable();
            $table->longText('face')->nullable();
            $table->longText('biophoto')->nullable();
            $table->string('name_with_biometric')->nullable();
            $table->timestamps();
        });
    }
    if (!Schema::hasColumn('biometrics', 'hrbliz_biometric_id')) {
        Schema::table('biometrics', function (Blueprint $table) {
            $table->unsignedBigInteger('hrbliz_biometric_id')->nullable();
        });
    }
});

test('command runner manifest returns allowed commands and devices', function () {
    Devices::create([
        'device_name' => 'Test Terminal 1',
        'serial_number' => 'SN123456',
        'ip_address' => '192.168.1.100',
        'is_active' => 1,
    ]);

    $response = $this->getJson('/api/command-runner/manifest');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'commands',
            'devices',
            'finger_names',
        ]);

    $data = $response->json();
    expect($data['success'])->toBeTrue();
    expect($data['commands'])->toHaveKey('biometrics:sync-device');
    expect($data['commands'])->toHaveKey('biometrics:check-device');
    expect($data['commands'])->toHaveKey('devices:pull-logs');
    expect($data['commands'])->toHaveKey('devices:clear-logs');
    expect(count($data['devices']))->toBeGreaterThanOrEqual(1);
});

test('command runner searches employees by PIN or name', function () {
    Biometrics::create([
        'biometric_id' => 1437,
        'name' => 'Juan Dela Cruz',
    ]);

    $response = $this->getJson('/api/command-runner/employees?q=1437');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'employees' => [
                '*' => ['biometric_id', 'name']
            ]
        ]);

    $data = $response->json();
    expect($data['employees'][0]['biometric_id'])->toBe('1437');
    expect($data['employees'][0]['name'])->toBe('Juan Dela Cruz');
});

test('command runner rejects unauthorized commands with 422', function () {
    $response = $this->postJson('/api/command-runner/run', [
        'command' => 'migrate:fresh',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'success' => false,
        ]);
});

test('command runner requires PIN when command mandates it', function () {
    $response = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:check-device',
        'device_target' => 'all',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'success' => false,
        ]);
});

test('command runner successfully runs a whitelisted command and captures output', function () {
    $response = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:command-status',
        'params' => [
            'limit' => 5,
        ],
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'exit_code',
            'command',
            'output',
            'duration',
            'duration_ms',
            'executed_at',
        ]);

    $data = $response->json();
    expect($data['success'])->toBeTrue();
    expect($data['exit_code'])->toBe(0);
    expect($data['output'])->not->toBeEmpty();
});

test('biometrics:delete-user enforces strict deletion using exact written PIN without translation', function () {
    $dev = Devices::create([
        'device_name' => 'Registration Device 161',
        'serial_number' => 'UCR_TEST_DELETE',
        'ip_address' => '192.168.5.161',
        'is_active' => 1,
    ]);

    // Create a biometric record with a different ID (493) to ensure it is NOT substituted
    Biometrics::create([
        'biometric_id' => 493,
        'name' => 'Existing User',
    ]);

    $cmdService = app(\App\Services\DeviceCommandService::class);
    $cmdService->clearCommands('UCR_TEST_DELETE');

    // Run strict deletion for PIN 5180
    $exitCode = $this->artisan('biometrics:delete-user', [
        'pin' => '5180',
        'device_sn' => 'UCR_TEST_DELETE',
    ])->run();

    expect($exitCode)->toBe(0);

    $queued = $cmdService->getPendingCommands('UCR_TEST_DELETE');
    expect($queued)->toHaveCount(1);
    expect($queued[0]['command'])->toBe('DATA DELETE USER PIN=5180');
    expect($queued[0]['command'])->not->toContain('493');

    $cmdService->clearCommands('UCR_TEST_DELETE');
});

test('command runner manifest returns all receive sync devices without pagination limit', function () {
    for ($i = 1; $i <= 15; $i++) {
        Devices::create([
            'device_name' => "Receive Sync Terminal {$i}",
            'serial_number' => "SN_SYNC_{$i}",
            'ip_address' => "192.168.10.{$i}",
            'is_active' => 1,
            'is_hrbliz' => $i > 12 ? 1 : 0,
            'receiver_by_default' => 1,
        ]);
    }

    Devices::create([
        'device_name' => 'HRBLIZ Send-Only Terminal',
        'serial_number' => 'SN_SEND_ONLY',
        'ip_address' => '192.168.10.200',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 0,
    ]);

    $response = $this->getJson('/api/command-runner/manifest');
    $response->assertStatus(200);

    $devices = collect($response->json('devices'));
    $receiveSync = $devices->filter(fn($d) => $d['receiver_by_default'] === true);
    $sendOnly = $devices->filter(fn($d) => $d['receiver_by_default'] === false);

    expect($receiveSync->count())->toBeGreaterThanOrEqual(15);
    expect($sendOnly->pluck('serial_number'))->toContain('SN_SEND_ONLY');
});

test('command runner supports multiselect device_targets and enforces HRBLIZ send-only guard', function () {
    $dev1 = Devices::create([
        'device_name' => 'Multi Target 1',
        'serial_number' => 'SN_MULTI_1',
        'ip_address' => '192.168.20.1',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);
    $dev2 = Devices::create([
        'device_name' => 'Multi Target 2',
        'serial_number' => 'SN_MULTI_2',
        'ip_address' => '192.168.20.2',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);
    $sendOnlyHrbliz = Devices::create([
        'device_name' => 'HRBLIZ ReadOnly',
        'serial_number' => 'SN_HRB_RO',
        'ip_address' => '192.168.20.3',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 0,
    ]);

    // Multi-device execution succeeds and combines output for both devices
    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:command-status',
        'device_target' => 'multiple',
        'device_targets' => [$dev1->id, $dev2->id],
        'params' => ['limit' => 5],
    ]);

    $res->assertStatus(200)
        ->assertJson([
            'success' => true,
            'exit_code' => 0,
            'devices_executed' => 2,
        ]);
    expect($res->json('output'))->toContain('Multi Target 1');
    expect($res->json('output'))->toContain('Multi Target 2');

    // Multi-device write command blocks if any selected device is HRBLIZ send-only
    $blocked = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-device',
        'device_target' => 'multiple',
        'device_targets' => [$dev1->id, $sendOnlyHrbliz->id],
    ]);

    $blocked->assertStatus(422)
        ->assertJson(['success' => false]);
});

test('paginated devices endpoint filters receive sync vs send-only devices', function () {
    Devices::create([
        'device_name' => 'Std Sync Dev',
        'serial_number' => 'SN_STD_SYNC',
        'ip_address' => '192.168.30.1',
        'is_active' => 1,
        'is_hrbliz' => 0,
        'receiver_by_default' => 1,
    ]);
    Devices::create([
        'device_name' => 'HRBLIZ Sync Dev',
        'serial_number' => 'SN_HRB_SYNC',
        'ip_address' => '192.168.30.2',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 1,
    ]);
    Devices::create([
        'device_name' => 'HRBLIZ SendOnly Dev',
        'serial_number' => 'SN_HRB_SO',
        'ip_address' => '192.168.30.3',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 0,
    ]);

    $syncRes = $this->getJson('/api/devices/paginated?receiver=1&per_page=all');
    $syncRes->assertStatus(200);
    $syncNames = collect($syncRes->json('data'))->pluck('device_name');
    expect($syncNames)->toContain('Std Sync Dev');
    expect($syncNames)->toContain('HRBLIZ Sync Dev');
    expect($syncNames)->not->toContain('HRBLIZ SendOnly Dev');

    $soRes = $this->getJson('/api/devices/paginated?receiver=0&per_page=all');
    $soRes->assertStatus(200);
    $soNames = collect($soRes->json('data'))->pluck('device_name');
    expect($soNames)->toContain('HRBLIZ SendOnly Dev');
    expect($soNames)->not->toContain('Std Sync Dev');
});

test('command runner supports multiselect target users across multiple devices for biometrics:sync-device', function () {
    $cmdService = app(\App\Services\DeviceCommandService::class);

    $dev1 = Devices::create([
        'device_name' => 'Sync Multi Dev 1',
        'serial_number' => 'SN_UMULTI_1',
        'ip_address' => '192.168.40.1',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);
    $dev2 = Devices::create([
        'device_name' => 'Sync Multi Dev 2',
        'serial_number' => 'SN_UMULTI_2',
        'ip_address' => '192.168.40.2',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    $tpl = json_encode([
        ['Finger_ID' => '1', 'Size' => '900', 'Valid' => '1', 'Template' => 'TPL_DATA_1'],
    ]);

    Biometrics::create(['biometric_id' => 7001, 'name' => 'Alice Target', 'biometric' => $tpl]);
    Biometrics::create(['biometric_id' => 7002, 'name' => 'Bob Target', 'biometric' => $tpl]);
    Biometrics::create(['biometric_id' => 7003, 'name' => 'Charlie Excluded', 'biometric' => $tpl]);

    $cmdService->clearCommands('SN_UMULTI_1');
    $cmdService->clearCommands('SN_UMULTI_2');

    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-device',
        'device_target' => 'multiple',
        'device_targets' => [$dev1->id, $dev2->id],
        'pins' => ['7001', '7002'],
        'params' => ['no_clean' => true, 'table' => true],
    ]);

    $res->assertStatus(200)
        ->assertJson([
            'success' => true,
            'exit_code' => 0,
            'devices_executed' => 2,
            'users_executed' => 2,
            'runs_executed' => 2,
        ]);

    expect($res->json('command'))->toContain('--pin=7001,7002');
    expect($res->json('output'))->toContain('Sync Multi Dev 1');
    expect($res->json('output'))->toContain('Sync Multi Dev 2');
    expect($res->json('output'))->toContain('Alice Target');
    expect($res->json('output'))->toContain('Bob Target');
    expect($res->json('output'))->not->toContain('Charlie Excluded');

    $cmdsDev1 = collect($cmdService->getPendingCommands('SN_UMULTI_1'))->pluck('command')->implode("\n");
    $cmdsDev2 = collect($cmdService->getPendingCommands('SN_UMULTI_2'))->pluck('command')->implode("\n");

    expect($cmdsDev1)->toContain('PIN=7001')->toContain('PIN=7002')->not->toContain('PIN=7003');
    expect($cmdsDev2)->toContain('PIN=7001')->toContain('PIN=7002')->not->toContain('PIN=7003');

    $cmdService->clearCommands('SN_UMULTI_1');
    $cmdService->clearCommands('SN_UMULTI_2');
});

test('command runner iterates per-PIN across multiple devices for single-PIN commands and validates PINs', function () {
    $dev1 = Devices::create([
        'device_name' => 'Status Dev A',
        'serial_number' => 'SN_STAT_A',
        'ip_address' => '192.168.41.1',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);
    $dev2 = Devices::create([
        'device_name' => 'Status Dev B',
        'serial_number' => 'SN_STAT_B',
        'ip_address' => '192.168.41.2',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create(['biometric_id' => 7101, 'name' => 'Maria Santos']);
    Biometrics::create(['biometric_id' => 7102, 'name' => 'Pedro Reyes']);

    // 2 devices x 2 users = 4 runs for biometrics:command-status
    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:command-status',
        'device_target' => 'multiple',
        'device_targets' => [$dev1->id, $dev2->id],
        'pins' => ['7101', '7102', '7101'], // duplicate should be deduplicated
        'params' => ['limit' => 5],
    ]);

    $res->assertStatus(200)
        ->assertJson([
            'success' => true,
            'exit_code' => 0,
            'devices_executed' => 2,
            'users_executed' => 2,
            'runs_executed' => 4,
        ]);

    $output = $res->json('output');
    expect($output)->toContain('[1/4]');
    expect($output)->toContain('[4/4]');
    expect($output)->toContain('PIN 7101 (Maria Santos)');
    expect($output)->toContain('PIN 7102 (Pedro Reyes)');

    // Rejects invalid non-numeric PINs with 422
    $invalid = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-device',
        'device_target' => 'all',
        'pins' => ['7101', 'invalid_pin'],
    ]);

    $invalid->assertStatus(422)
        ->assertJson(['success' => false]);
});

test('command runner manifest exposes native_multi_pin_commands and employee search returns total count', function () {
    Biometrics::create(['biometric_id' => 7201, 'name' => 'Search User One']);
    Biometrics::create(['biometric_id' => 7202, 'name' => 'Search User Two']);

    $manifest = $this->getJson('/api/command-runner/manifest');
    $manifest->assertStatus(200);
    expect($manifest->json('native_multi_pin_commands'))->toContain('biometrics:sync-device');
    expect($manifest->json('native_multi_pin_commands'))->toContain('biometrics:delete-user');
    expect($manifest->json('native_multi_pin_commands'))->toContain('app:biometric-delete');

    $empRes = $this->getJson('/api/command-runner/employees?q=Search+User&limit=1');
    $empRes->assertStatus(200);
    expect($empRes->json('employees'))->toHaveCount(1);
    expect($empRes->json('total'))->toBeGreaterThanOrEqual(2);
});

test('multi-user sync preserves HRBLIZ dual-ID selection per device without altering HRBLIZ logic', function () {
    $cmdService = app(\App\Services\DeviceCommandService::class);

    $stdDev = Devices::create([
        'device_name' => 'Standard Attendance Dev',
        'serial_number' => 'SN_STD_DUAL',
        'ip_address' => '192.168.42.1',
        'is_active' => 1,
        'is_hrbliz' => 0,
        'receiver_by_default' => 1,
    ]);
    $hrbDev = Devices::create([
        'device_name' => 'HRBLIZ Receive Sync Dev',
        'serial_number' => 'SN_HRB_DUAL',
        'ip_address' => '192.168.42.2',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 1,
    ]);

    $tpl = json_encode([
        ['Finger_ID' => '2', 'Size' => '850', 'Valid' => '1', 'Template' => 'TPL_DUAL_2'],
    ]);

    Biometrics::create([
        'biometric_id' => 8101,
        'hrbliz_biometric_id' => 9101,
        'name' => 'Dual ID User One',
        'biometric' => $tpl,
    ]);
    Biometrics::create([
        'biometric_id' => 8102,
        'hrbliz_biometric_id' => 9102,
        'name' => 'Dual ID User Two',
        'biometric' => $tpl,
    ]);

    $cmdService->clearCommands('SN_STD_DUAL');
    $cmdService->clearCommands('SN_HRB_DUAL');

    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-device',
        'device_target' => 'multiple',
        'device_targets' => [$stdDev->id, $hrbDev->id],
        'pins' => ['8101', '8102'],
        'params' => ['no_clean' => true, 'table' => true],
    ]);

    $res->assertStatus(200)
        ->assertJson([
            'success' => true,
            'devices_executed' => 2,
            'users_executed' => 2,
            'runs_executed' => 2,
        ]);

    $stdCmds = collect($cmdService->getPendingCommands('SN_STD_DUAL'))->pluck('command')->implode("\n");
    $hrbCmds = collect($cmdService->getPendingCommands('SN_HRB_DUAL'))->pluck('command')->implode("\n");

    // Standard device receives biometric_id (8101, 8102)
    expect($stdCmds)->toContain('PIN=8101')->toContain('PIN=8102')
        ->not->toContain('PIN=9101')->not->toContain('PIN=9102');

    // HRBLIZ device receives hrbliz_biometric_id (9101, 9102)
    expect($hrbCmds)->toContain('PIN=9101')->toContain('PIN=9102')
        ->not->toContain('PIN=8101')->not->toContain('PIN=8102');

    $cmdService->clearCommands('SN_STD_DUAL');
    $cmdService->clearCommands('SN_HRB_DUAL');
});

test('command runner manifest exposes native_multi_pin_commands and employee search returns total', function () {
    Biometrics::create(['biometric_id' => 2752, 'name' => 'Teh, Doreen Rae Gomez']);
    Biometrics::create(['biometric_id' => 27520, 'name' => 'Other User']);
    Biometrics::create(['biometric_id' => 1437, 'name' => 'Juan Dela Cruz']);

    $manifest = $this->getJson('/api/command-runner/manifest');
    $manifest->assertStatus(200);
    expect($manifest->json('native_multi_pin_commands'))->toContain('biometrics:sync-device');
    expect($manifest->json('native_multi_pin_commands'))->toContain('biometrics:delete-user');
    expect($manifest->json('native_multi_pin_commands'))->toContain('app:biometric-delete');

    // Exact PIN match should be prioritized first and total returned
    $search = $this->getJson('/api/command-runner/employees?q=2752');
    $search->assertStatus(200);
    expect($search->json('total'))->toBe(2);
    expect($search->json('employees.0.biometric_id'))->toBe('2752');
    expect($search->json('employees.0.name'))->toBe('Teh, Doreen Rae Gomez');

    // Empty search lists enrolled users for dropdown browsing
    $browse = $this->getJson('/api/command-runner/employees?limit=2');
    $browse->assertStatus(200);
    expect(count($browse->json('employees')))->toBe(2);
    expect($browse->json('total'))->toBeGreaterThanOrEqual(3);
});

test('command runner syncs multiple selected target users across multiple selected devices natively', function () {
    $dev1 = Devices::create([
        'device_name' => 'Lobby Terminal 1',
        'serial_number' => 'SN_MU_SYNC_1',
        'ip_address' => '192.168.40.1',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);
    $dev2 = Devices::create([
        'device_name' => 'Lobby Terminal 2',
        'serial_number' => 'SN_MU_SYNC_2',
        'ip_address' => '192.168.40.2',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    $tpl = json_encode([
        ['Finger_ID' => '0', 'Size' => '500', 'Valid' => '1', 'Template' => 'TPL_DATA_0'],
    ]);

    Biometrics::create([
        'biometric_id' => 2752,
        'name' => 'Teh, Doreen Rae Gomez',
        'biometric' => $tpl,
    ]);
    Biometrics::create([
        'biometric_id' => 1437,
        'name' => 'Dela Cruz, Juan',
        'biometric' => $tpl,
    ]);
    Biometrics::create([
        'biometric_id' => 9999,
        'name' => 'Unselected Employee',
        'biometric' => $tpl,
    ]);

    $cmdService = app(\App\Services\DeviceCommandService::class);
    $cmdService->clearCommands('SN_MU_SYNC_1');
    $cmdService->clearCommands('SN_MU_SYNC_2');

    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-device',
        'device_target' => 'multiple',
        'device_targets' => [$dev1->id, $dev2->id],
        'pins' => ['2752', '1437', '2752'], // duplicate should be deduplicated
        'params' => [
            'no_clean' => true,
            'table' => true,
        ],
    ]);

    $res->assertStatus(200)
        ->assertJson([
            'success' => true,
            'exit_code' => 0,
            'devices_executed' => 2,
            'users_executed' => 2,
            'runs_executed' => 2,
        ]);

    expect($res->json('command'))->toContain('--pin=2752,1437');
    expect($res->json('output'))->toContain('Lobby Terminal 1');
    expect($res->json('output'))->toContain('Lobby Terminal 2');
    expect($res->json('output'))->toContain('2 User(s): 2752, 1437');

    foreach (['SN_MU_SYNC_1', 'SN_MU_SYNC_2'] as $sn) {
        $queued = collect($cmdService->getPendingCommands($sn))->pluck('command')->implode("\n");
        expect($queued)->toContain('PIN=2752');
        expect($queued)->toContain('PIN=1437');
        expect($queued)->not->toContain('PIN=9999');
        $cmdService->clearCommands($sn);
    }
});

test('command runner iterates per device and per user for single-PIN commands and labels output headers', function () {
    $dev1 = Devices::create([
        'device_name' => 'ER Terminal A',
        'serial_number' => 'SN_ITER_1',
        'ip_address' => '192.168.41.1',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);
    $dev2 = Devices::create([
        'device_name' => 'ER Terminal B',
        'serial_number' => 'SN_ITER_2',
        'ip_address' => '192.168.41.2',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create(['biometric_id' => 3001, 'name' => 'Santos, Maria']);
    Biometrics::create(['biometric_id' => 3002, 'name' => 'Reyes, Jose']);

    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:command-status',
        'device_target' => 'multiple',
        'device_targets' => [$dev1->id, $dev2->id],
        'pins' => ['3001', '3002'],
        'params' => ['limit' => 5],
    ]);

    $res->assertStatus(200)
        ->assertJson([
            'success' => true,
            'exit_code' => 0,
            'devices_executed' => 2,
            'users_executed' => 2,
            'runs_executed' => 4,
        ]);

    $output = $res->json('output');
    expect($output)->toContain('[1/4] ER Terminal A');
    expect($output)->toContain('PIN 3001 (Santos, Maria)');
    expect($output)->toContain('[4/4] ER Terminal B');
    expect($output)->toContain('PIN 3002 (Reyes, Jose)');
});

test('command runner dispatches multiple target users natively to biometrics:delete-user', function () {
    $dev = Devices::create([
        'device_name' => 'Queue Only Test Device',
        'serial_number' => 'SN_DEL_MULTI',
        'ip_address' => '',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    $cmdService = app(\App\Services\DeviceCommandService::class);
    $cmdService->clearCommands('SN_DEL_MULTI');

    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:delete-user',
        'device_target' => (string)$dev->id,
        'device_targets' => [$dev->id],
        'pins' => ['5180', '5181'],
    ]);

    $res->assertStatus(200)
        ->assertJson([
            'success' => true,
            'exit_code' => 0,
            'devices_executed' => 1,
            'users_executed' => 2,
            'runs_executed' => 1,
        ]);

    expect($res->json('command'))->toContain('biometrics:delete-user 5180,5181 SN_DEL_MULTI');

    $queued = collect($cmdService->getPendingCommands('SN_DEL_MULTI'))->pluck('command')->all();
    expect($queued)->toContain('DATA DELETE USER PIN=5180');
    expect($queued)->toContain('DATA DELETE USER PIN=5181');

    $cmdService->clearCommands('SN_DEL_MULTI');
});

test('command runner rejects invalid non-numeric PINs in pins array with 422', function () {
    $res = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-device',
        'device_target' => 'all',
        'pins' => ['2752', 'not-a-pin'],
    ]);

    $res->assertStatus(422)
        ->assertJson([
            'success' => false,
        ]);
    expect($res->json('message'))->toContain('Invalid Biometric PIN');
});
