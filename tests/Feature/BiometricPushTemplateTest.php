<?php

use App\Models\Biometrics;
use App\Models\Devices;
use App\Services\DeviceCommandService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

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
            $table->string('name')->nullable();
            $table->integer('privilege')->default(0);
            $table->longText('biometric')->nullable();
            $table->string('name_with_biometric')->nullable();
            $table->timestamps();
        });
    }

    if (!Schema::hasColumn('biometrics', 'hrbliz_biometric_id')) {
        Schema::table('biometrics', function (Blueprint $table) {
            $table->unsignedBigInteger('hrbliz_biometric_id')->nullable()->after('biometric_id');
        });
    }

    app(DeviceCommandService::class)->clearCommands();
    Devices::query()->delete();

    // Source device
    Devices::create([
        'device_name' => 'Device Source',
        'serial_number' => 'DEV_SN_SOURCE',
        'ip_address' => '192.168.1.50',
        'is_active' => 1,
        'is_registration' => 1,
    ]);

    // Target device
    Devices::create([
        'device_name' => 'Device Target',
        'serial_number' => 'DEV_SN_TARGET',
        'ip_address' => '192.168.1.51',
        'is_active' => 1,
    ]);
});

afterEach(function () {
    app(DeviceCommandService::class)->clearCommands();
    Devices::query()->delete();
});

test('pushing FP PIN line to /iclock/cdata saves template to DB and queues sync command for target devices in file', function () {
    $user = Biometrics::create([
        'biometric_id' => 99881,
        'name' => 'Push Test User',
        'privilege' => 1,
        'biometric' => 'NOT_YET_REGISTERED',
    ]);

    $payload = "FP PIN=99881\tFID=3\tSize=612\tValid=1\tTMP=SAMPLE_BASE64_TEMPLATE";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_SOURCE',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);
    expect($response->getContent())->toContain('OK');

    // Verify DB updated
    $user->refresh();
    $templates = json_decode($user->biometric, true);
    expect($templates)->toHaveCount(1);
    expect($templates[0]['Finger_ID'])->toBe('3');
    expect($templates[0]['Size'])->toBe('612');
    expect($templates[0]['Template'])->toBe('SAMPLE_BASE64_TEMPLATE');

    // Verify sync queued for DEV_SN_TARGET (DATA USER to ensure user exists + DATA UPDATE for template)
    $commandService = app(DeviceCommandService::class);
    $commands = $commandService->getAllCommands('DEV_SN_TARGET');
    expect($commands)->toHaveCount(2);
    expect($commands[0]['command'])->toContain('DATA USER PIN=99881');
    expect($commands[1]['command'])->toContain('DATA UPDATE fingertmp');
    expect($commands[1]['command'])->toContain('PIN=99881');
    expect($commands[1]['command'])->toContain('FID=3');

    $user->delete();
});

test('pushing template to /iclock/fdata saves template to DB and queues sync command in file', function () {
    $user = Biometrics::create([
        'biometric_id' => 99882,
        'name' => 'Fdata Test User',
        'privilege' => 0,
        'biometric' => null,
    ]);

    $payload = "PIN=99882\tFingerID=6\tSize=780\tValid=1\tTemplate=FDATA_TEMPLATE_XYZ";

    $response = $this->call(
        'POST',
        '/iclock/fdata?SN=DEV_SN_SOURCE',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);
    expect($response->getContent())->toContain('OK');

    // Verify DB updated
    $user->refresh();
    $templates = json_decode($user->biometric, true);
    expect($templates)->toHaveCount(1);
    expect($templates[0]['Finger_ID'])->toBe('6');
    expect($templates[0]['Template'])->toBe('FDATA_TEMPLATE_XYZ');

    $user->delete();
});

test('pushing template from operating device (is_registration=0) saves template to DB and broadcasts to target devices', function () {
    Devices::create([
        'device_name' => 'Operating Terminal',
        'serial_number' => 'DEV_SN_OPERATING',
        'ip_address' => '192.168.1.52',
        'is_active' => 1,
        'is_registration' => 0,
    ]);

    $user = Biometrics::create([
        'biometric_id' => 99883,
        'name' => 'Operating Device User',
        'privilege' => 0,
        'biometric' => null,
    ]);

    app(DeviceCommandService::class)->clearCommands();

    $payload = "FP PIN=99883\tFID=2\tSize=640\tValid=1\tTMP=OPERATING_TERMINAL_TEMPLATE";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_OPERATING',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);

    // Verify DB updated with template from operating terminal
    $user->refresh();
    $templates = json_decode($user->biometric, true);
    expect($templates)->toHaveCount(1);
    expect($templates[0]['Finger_ID'])->toBe('2');
    expect($templates[0]['Template'])->toBe('OPERATING_TERMINAL_TEMPLATE');

    // Verify broadcast queued for other devices (DEV_SN_SOURCE & DEV_SN_TARGET)
    $commandService = app(DeviceCommandService::class);
    $cmdsTarget = $commandService->getAllCommands('DEV_SN_TARGET');
    $cmdsSource = $commandService->getAllCommands('DEV_SN_SOURCE');
    $cmdsOperating = $commandService->getAllCommands('DEV_SN_OPERATING');

    expect($cmdsTarget)->toHaveCount(2);
    expect($cmdsSource)->toHaveCount(2);
    expect($cmdsOperating)->toHaveCount(0); // Source operating device excluded from queue

    $user->delete();
});

test('overwriting an existing finger on an operating device updates DB template and broadcasts new template', function () {
    Devices::create([
        'device_name' => 'Ward Terminal',
        'serial_number' => 'DEV_SN_WARD',
        'ip_address' => '192.168.1.53',
        'is_active' => 1,
        'is_registration' => 0,
    ]);

    $initialTemplates = [
        ['Finger_ID' => '6', 'Size' => '700', 'Valid' => '1', 'Template' => 'OLD_TEMPLATE_6'],
    ];

    $user = Biometrics::create([
        'biometric_id' => 99884,
        'name' => 'Overwrite User',
        'privilege' => 0,
        'biometric' => json_encode($initialTemplates),
    ]);

    app(DeviceCommandService::class)->clearCommands();

    // Push new template for finger 6 on Ward Terminal (is_registration = 0)
    $payload = "FP PIN=99884\tFID=6\tSize=850\tValid=1\tTMP=NEW_OVERWRITTEN_TEMPLATE_6";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_WARD',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);

    // 1. Verify DB is updated with the NEW template string
    $user->refresh();
    $updatedTemplates = json_decode($user->biometric, true);
    expect($updatedTemplates)->toHaveCount(1);
    expect($updatedTemplates[0]['Finger_ID'])->toBe('6');
    expect($updatedTemplates[0]['Template'])->toBe('NEW_OVERWRITTEN_TEMPLATE_6');
    expect($updatedTemplates[0]['Size'])->toBe('850');

    // 2. Verify broadcast commands were queued with the updated template
    $commandService = app(DeviceCommandService::class);
    $cmdsTarget = $commandService->getAllCommands('DEV_SN_TARGET');
    expect($cmdsTarget)->toHaveCount(2);
    expect($cmdsTarget[0]['command'])->toContain('DATA USER PIN=99884');
    expect($cmdsTarget[0]['command'])->toContain('TZ=0000000000000000');
    expect($cmdsTarget[1]['command'])->toContain('DATA UPDATE fingertmp');
    expect($cmdsTarget[1]['command'])->toContain('FID=6');
    expect($cmdsTarget[1]['command'])->toContain('TMP=NEW_OVERWRITTEN_TEMPLATE_6');

    $user->delete();
});

test('syncing user with incoming TZ=0 forces TZ=0000000000000000 preventing Invalid Time Period', function () {
    $payload = "PIN=99885\tName=Timezone Test User\tPri=0\tPasswd=\tCard=0\tGrp=0\tTZ=0";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_SOURCE&table=USER',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);

    $commandService = app(DeviceCommandService::class);
    $cmds = $commandService->getAllCommands('DEV_SN_TARGET');
    expect($cmds)->toHaveCount(1);
    expect($cmds[0]['command'])->toContain('DATA USER PIN=99885');
    // Must enforce Grp=1 and TZ=0000000000000000 (24/7 access) instead of Grp=0 and TZ=0
    expect($cmds[0]['command'])->toContain('Grp=1');
    expect($cmds[0]['command'])->toContain('TZ=0000000000000000');
    expect($cmds[0]['command'])->not->toContain("TZ=0\t");

    // DEV_SN_SOURCE also receives corrective command to fix its local memory
    $cmdsSource = $commandService->getAllCommands('DEV_SN_SOURCE');
    expect($cmdsSource)->toHaveCount(1);
    expect($cmdsSource[0]['command'])->toContain('DATA USER PIN=99885');
    expect($cmdsSource[0]['command'])->toContain('Grp=1');
    expect($cmdsSource[0]['command'])->toContain('TZ=0000000000000000');
});

test('pushing user with TZ=0 for existing user whose name and privilege are identical still triggers timezone correction back to device', function () {
    // Pre-create user in biometrics so isUserIdentical returns true
    \App\Models\Biometrics::create([
        'biometric_id' => 99886,
        'name' => 'Existing Identical User',
        'privilege' => 0,
    ]);

    $payload = "PIN=99886\tName=Existing Identical User\tPri=0\tPasswd=\tCard=0\tGrp=0\tTZ=0";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_SOURCE&table=USER',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);

    $commandService = app(DeviceCommandService::class);
    $cmdsSource = $commandService->getAllCommands('DEV_SN_SOURCE');
    expect($cmdsSource)->toHaveCount(1);
    expect($cmdsSource[0]['command'])->toContain('DATA USER PIN=99886');
    expect($cmdsSource[0]['command'])->toContain('Grp=1');
    expect($cmdsSource[0]['command'])->toContain('TZ=0000000000000000');
});

test('getrequest runtime safeguard rewrites stale queued TZ=0000000100000000 and TZ=1 commands to TZ=0000000000000000', function () {
    $cmdService = app(\App\Services\DeviceCommandService::class);
    $cmdService->queueCommand('SN_STALE_TZ', "DATA USER PIN=2812\tPIN2=2812\tName=Test\tPri=0\tPasswd=\tCard=0\tGrp=1\tTZ=0000000100000000");
    $cmdService->queueCommand('SN_STALE_TZ', "DATA USER PIN=2813\tPIN2=2813\tName=Test2\tPri=0\tPasswd=\tCard=0\tGrp=1\tTZ=1");

    $response = $this->get('/iclock/getrequest?SN=SN_STALE_TZ');
    $response->assertStatus(200);

    $body = $response->getContent();
    expect($body)->toContain("PIN=2812")
        ->and($body)->toContain("PIN=2813")
        ->and($body)->not->toContain("TZ=0000000100000000")
        ->and($body)->not->toContain("\tTZ=1")
        ->and(substr_count($body, "TZ=0000000000000000"))->toBe(2);
});

test('new unknown device connecting via ADMS is automatically registered in devices table with serial number and IP', function () {
    $newSn = 'ZKT_BRAND_NEW_9999';
    $ip = '192.168.1.99';

    $response = $this->call(
        'GET',
        "/iclock/cdata?SN={$newSn}",
        [],
        [],
        [],
        ['REMOTE_ADDR' => $ip]
    );

    $response->assertStatus(200);

    $device = Devices::where('serial_number', $newSn)->first();
    expect($device)->not->toBeNull();
    expect($device->serial_number)->toBe($newSn);
    expect($device->ip_address)->toBe($ip);
    expect($device->is_active)->toBeTrue();
    expect($device->device_name)->toBe('Terminal 9999');
    expect($device->last_seen_at)->not->toBeNull();
});

test('device created in UMIS without serial number is automatically bound when it connects via ADMS', function () {
    $existingIp = '192.168.1.88';
    $boundSn = 'ZKT_BOUND_8888';

    // Simulate device registered in UMIS UI with only IP address
    $umisDevice = Devices::create([
        'device_name' => 'HR Terminal Unbound',
        'serial_number' => null,
        'ip_address' => $existingIp,
        'is_active' => 0,
    ]);

    $response = $this->call(
        'GET',
        "/iclock/cdata?SN={$boundSn}",
        [],
        [],
        [],
        ['REMOTE_ADDR' => $existingIp]
    );

    $response->assertStatus(200);

    $umisDevice->refresh();
    expect($umisDevice->serial_number)->toBe($boundSn);
    expect($umisDevice->is_active)->toBeTrue();
    expect($umisDevice->last_seen_at)->not->toBeNull();

    // Verify no duplicate device was created
    $count = Devices::where('ip_address', $existingIp)->count();
    expect($count)->toBe(1);
});

test('known device connecting via ADMS updates its last_seen_at and ip_address', function () {
    $device = Devices::where('serial_number', 'DEV_SN_SOURCE')->first();
    $oldSeen = $device->last_seen_at;
    $newIp = '192.168.1.77';

    $response = $this->call(
        'GET',
        '/iclock/cdata?SN=DEV_SN_SOURCE',
        [],
        [],
        [],
        ['REMOTE_ADDR' => $newIp]
    );

    $response->assertStatus(200);

    $device->refresh();
    expect($device->ip_address)->toBe($newIp);
    expect($device->last_seen_at)->not->toBeNull();
});

test('processing raw USER line through LogsService without table query param executes without isIdentical error and queues user sync', function () {
    $payload = "USER PIN=493\tName=Caimor, Reenjay Magaan\tPri=14\tPasswd=\tCard=\tGrp=129\tTZ=1";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_SOURCE',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);

    $commandService = app(DeviceCommandService::class);
    $cmds = $commandService->getAllCommands('DEV_SN_TARGET');
    expect($cmds)->toHaveCount(1);
    expect($cmds[0]['command'])->toContain('DATA USER PIN=493');
    expect($cmds[0]['command'])->toContain('Pri=14');
});

test('live fingerprint registration push skips HRBLIZ device with receiver_by_default = 0 and delivers to HRBLIZ device with receiver_by_default = 1', function () {
    // 1. HRBLIZ device with receiver_by_default = 0 (attend-only)
    Devices::create([
        'device_name' => 'HRBLIZ Turnstile Send-Only',
        'serial_number' => 'DEV_SN_HRBLIZ_NO_RECV',
        'ip_address' => '192.168.1.60',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 0,
    ]);

    // 2. HRBLIZ device with receiver_by_default = 1 (receives sync)
    Devices::create([
        'device_name' => 'HRBLIZ Turnstile Receiving',
        'serial_number' => 'DEV_SN_HRBLIZ_RECV_1',
        'ip_address' => '192.168.1.61',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 1,
    ]);

    $user = Biometrics::create([
        'biometric_id' => 99890,
        'hrbliz_biometric_id' => 77890,
        'name' => 'Live HRBLIZ Test User',
        'privilege' => 0,
        'biometric' => 'NOT_YET_REGISTERED',
    ]);

    app(DeviceCommandService::class)->clearCommands();

    $payload = "FP PIN=99890\tFID=2\tSize=700\tValid=1\tTMP=LIVE_REGISTRATION_TMP";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_SOURCE',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);

    $commandService = app(DeviceCommandService::class);

    // HRBLIZ device with receiver_by_default = 0 must receive ZERO commands
    expect($commandService->getAllCommands('DEV_SN_HRBLIZ_NO_RECV'))->toBeEmpty();

    // HRBLIZ device with receiver_by_default = 1 receives sync using hrbliz_biometric_id (77890)
    $hrbCmds = $commandService->getAllCommands('DEV_SN_HRBLIZ_RECV_1');
    expect($hrbCmds)->not->toBeEmpty();
    expect($hrbCmds[0]['command'])->toContain('DATA USER PIN=77890');
    expect($hrbCmds[1]['command'])->toContain('PIN=77890');

    // Standard target device receives commands using standard PIN 99890
    $stdCmds = $commandService->getAllCommands('DEV_SN_TARGET');
    expect($stdCmds)->not->toBeEmpty();
    expect($stdCmds[0]['command'])->toContain('DATA USER PIN=99890');
    expect($stdCmds[1]['command'])->toContain('DATA UPDATE fingertmp');
    expect($stdCmds[1]['command'])->toContain('PIN=99890');

    $user->delete();
});

test('live user profile registration push skips HRBLIZ with receiver_by_default = 0 and syncs to receiver_by_default = 1', function () {
    Devices::create([
        'device_name' => 'HRBLIZ User Send-Only',
        'serial_number' => 'DEV_SN_HRBLIZ_U_0',
        'ip_address' => '192.168.1.62',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 0,
    ]);

    Devices::create([
        'device_name' => 'HRBLIZ User Receiving',
        'serial_number' => 'DEV_SN_HRBLIZ_U_1',
        'ip_address' => '192.168.1.63',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 1,
    ]);

    $user = Biometrics::create([
        'biometric_id' => 99891,
        'hrbliz_biometric_id' => 77891,
        'name' => 'Live User HRBLIZ Test',
        'privilege' => 0,
    ]);

    app(DeviceCommandService::class)->clearCommands();

    $payload = "PIN=99891\tName=Live User HRBLIZ Test\tPri=0\tPasswd=\tCard=0\tGrp=0\tTZ=0";

    $response = $this->call(
        'POST',
        '/iclock/cdata?SN=DEV_SN_SOURCE&table=USER',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'text/plain'],
        $payload
    );

    $response->assertStatus(200);

    $commandService = app(DeviceCommandService::class);

    // HRBLIZ device with receiver_by_default = 0 receives ZERO commands
    expect($commandService->getAllCommands('DEV_SN_HRBLIZ_U_0'))->toBeEmpty();

    // HRBLIZ device with receiver_by_default = 1 receives DATA USER with hrbliz_biometric_id 77891
    $hrbUserCmds = $commandService->getAllCommands('DEV_SN_HRBLIZ_U_1');
    expect($hrbUserCmds)->toHaveCount(1);
    expect($hrbUserCmds[0]['command'])->toContain('DATA USER PIN=77891');

    // Standard device receives DATA USER with PIN=99891
    $stdCmds = $commandService->getAllCommands('DEV_SN_TARGET');
    expect($stdCmds)->toHaveCount(1);
    expect($stdCmds[0]['command'])->toContain('DATA USER PIN=99891');

    $user->delete();
});


