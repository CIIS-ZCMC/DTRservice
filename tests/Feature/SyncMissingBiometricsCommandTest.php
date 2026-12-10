<?php

use App\Console\Commands\SyncMissingBiometricsToDevice;
use App\Models\Biometrics;
use App\Models\Devices;
use App\Services\BiometricSyncService;
use App\Services\DeviceCommandService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Testable subclass that injects deterministic live device snapshots instead of opening real SOAP sockets.
 */
class FakeSyncMissingBiometricsCommand extends SyncMissingBiometricsToDevice
{
    /** @var array<string, array|null> */
    public static array $snapshotsBySn = [];

    protected function fetchDeviceSnapshot(Devices $device, array $filterPins, int $timeout): ?array
    {
        $sn = (string)$device->serial_number;
        return array_key_exists($sn, self::$snapshotsBySn)
            ? self::$snapshotsBySn[$sn]
            : null;
    }
}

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
            $table->string('fp_version')->nullable();
            $table->boolean('is_active')->default(1);
            $table->boolean('is_registration')->default(0);
            $table->boolean('for_attendance')->default(1);
            $table->boolean('is_hrbliz')->default(0);
            $table->boolean('receiver_by_default')->nullable()->default(1);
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
                $table->boolean('receiver_by_default')->nullable()->default(1);
            }
            if (!Schema::hasColumn('devices', 'fp_version')) {
                $table->string('fp_version')->nullable();
            }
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
    } elseif (!Schema::hasColumn('biometrics', 'hrbliz_biometric_id')) {
        Schema::table('biometrics', function (Blueprint $table) {
            $table->unsignedBigInteger('hrbliz_biometric_id')->nullable();
        });
    }

    app(DeviceCommandService::class)->clearCommands();
    Devices::query()->delete();
    Biometrics::query()->delete();
    FakeSyncMissingBiometricsCommand::$snapshotsBySn = [];

    // Register testable command override for Artisan invocations
    $this->app->singleton(SyncMissingBiometricsToDevice::class, function ($app) {
        return new FakeSyncMissingBiometricsCommand(
            $app->make(BiometricSyncService::class),
            $app->make(DeviceCommandService::class)
        );
    });
    $this->app[\Illuminate\Contracts\Console\Kernel::class]->registerCommand(
        $this->app->make(SyncMissingBiometricsToDevice::class)
    );
});

test('pushes only missing users, missing/changed templates, profile fixes, and ghost cleanups while skipping up-to-date users and unknown device users', function () {
    Devices::create([
        'device_name' => 'Main Lobby',
        'serial_number' => 'DELTA_SN_001',
        'ip_address' => '192.168.10.50',
        'is_active' => 1,
        'is_hrbliz' => 0,
        'receiver_by_default' => 1,
    ]);

    // 1. Up-to-date user (should be completely skipped)
    Biometrics::create([
        'biometric_id' => 1001,
        'name' => 'Alice Synced',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '0', 'Size' => '100', 'Valid' => '1', 'Template' => 'TPL_ALICE_0'],
        ]),
    ]);

    // 2. Missing user (not on device at all)
    Biometrics::create([
        'biometric_id' => 1002,
        'name' => 'Bob Missing',
        'privilege' => 14,
        'biometric' => json_encode([
            ['Finger_ID' => '1', 'Size' => '120', 'Valid' => '1', 'Template' => 'TPL_BOB_1'],
            ['Finger_ID' => '6', 'Size' => '125', 'Valid' => '1', 'Template' => 'TPL_BOB_6'],
        ]),
    ]);

    // 3. Existing user with: wrong Name & TZ, unchanged slot 0, changed slot 1, missing slot 2, ghost slot 9
    Biometrics::create([
        'biometric_id' => 1003,
        'name' => 'Charlie Updated',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '0', 'Size' => '100', 'Valid' => '1', 'Template' => 'TPL_CHARLIE_0_SAME'],
            ['Finger_ID' => '1', 'Size' => '110', 'Valid' => '1', 'Template' => 'TPL_CHARLIE_1_NEW'],
            ['Finger_ID' => '2', 'Size' => '115', 'Valid' => '1', 'Template' => 'TPL_CHARLIE_2_MISSING'],
        ]),
    ]);

    FakeSyncMissingBiometricsCommand::$snapshotsBySn['DELTA_SN_001'] = [
        'users' => [
            1001 => ['pin1' => 1, 'pin2' => 1001, 'name' => 'Alice Synced', 'privilege' => 0, 'group' => '1', 'tz1' => '1', 'tz2' => '0', 'tz3' => '0'],
            1003 => ['pin1' => 3, 'pin2' => 1003, 'name' => 'Charlie OldName', 'privilege' => 0, 'group' => '1', 'tz1' => '0', 'tz2' => '0', 'tz3' => '0'],
            // Unknown user on device not in DB -> must NEVER be deleted
            9999 => ['pin1' => 99, 'pin2' => 9999, 'name' => 'Local Admin', 'privilege' => 14, 'group' => '1', 'tz1' => '1', 'tz2' => '0', 'tz3' => '0'],
        ],
        'templates' => [
            1001 => [0 => 'TPL_ALICE_0'],
            1003 => [
                0 => 'TPL_CHARLIE_0_SAME',
                1 => 'TPL_CHARLIE_1_OLD',
                9 => 'TPL_CHARLIE_9_GHOST',
            ],
            9999 => [0 => 'TPL_UNKNOWN_USER'],
        ],
    ];

    // Clear auto-sync commands queued by Biometrics model observer during test setup
    app(DeviceCommandService::class)->clearCommands();

    $this->artisan('biometrics:sync-missing', ['device_sn' => 'DELTA_SN_001'])
        ->assertExitCode(0);

    $commandService = app(DeviceCommandService::class);
    $cmds = array_map(fn($c) => $c['command'], $commandService->getAllCommands('DELTA_SN_001'));

    // Alice (1001) should have ZERO commands
    expect(collect($cmds)->filter(fn($c) => str_contains($c, 'PIN=1001')))->toHaveCount(0);

    // Unknown device user (9999) should NEVER be touched or deleted
    expect(collect($cmds)->filter(fn($c) => str_contains($c, '9999')))->toHaveCount(0);

    // Bob (1002) should get DATA USER + FID 1 + FID 6 (no blind 10-slot deletes)
    $bobCmds = collect($cmds)->filter(fn($c) => str_contains($c, 'PIN=1002'))->values()->all();
    expect($bobCmds)->toHaveCount(3);
    expect($bobCmds[0])->toContain('DATA USER PIN=1002')
        ->toContain('Name=Bob Missing')
        ->toContain('Pri=14');
    expect(implode("\n", $bobCmds))->toContain("DATA UPDATE fingertmp\tPIN=1002\tFID=1")
        ->toContain("DATA UPDATE fingertmp\tPIN=1002\tFID=6");

    // Charlie (1003) should get:
    // - DATA USER (profile fix for Name + TZ)
    // - DATA UPDATE fingertmp FID=1 (changed content)
    // - DATA UPDATE fingertmp FID=2 (missing slot)
    // - DATA DELETE FINGERTMP FID=9 (ghost slot)
    // And MUST NOT re-push unchanged FID=0
    $charlieCmds = collect($cmds)->filter(fn($c) => str_contains($c, 'PIN=1003'))->values()->all();
    expect($charlieCmds)->toHaveCount(4);
    expect(implode("\n", $charlieCmds))
        ->toContain('DATA USER PIN=1003')
        ->toContain('Name=Charlie Updated')
        ->toContain("DATA UPDATE fingertmp\tPIN=1003\tFID=1\tSize=110\tValid=1\tTMP=TPL_CHARLIE_1_NEW")
        ->toContain("DATA UPDATE fingertmp\tPIN=1003\tFID=2\tSize=115\tValid=1\tTMP=TPL_CHARLIE_2_MISSING")
        ->toContain("DATA DELETE FINGERTMP\tPIN=1003\tFID=9")
        ->not->toContain("FID=0\t");
});

test('respects --no-clean by not deleting ghost finger slots', function () {
    Devices::create([
        'device_name' => 'Clinic Gate',
        'serial_number' => 'DELTA_SN_002',
        'ip_address' => '192.168.10.51',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create([
        'biometric_id' => 2001,
        'name' => 'No Clean User',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '0', 'Size' => '100', 'Valid' => '1', 'Template' => 'TPL_2001_0'],
        ]),
    ]);

    FakeSyncMissingBiometricsCommand::$snapshotsBySn['DELTA_SN_002'] = [
        'users' => [
            2001 => ['pin1' => 1, 'pin2' => 2001, 'name' => 'No Clean User', 'privilege' => 0, 'group' => '1', 'tz1' => '1', 'tz2' => '0', 'tz3' => '0'],
        ],
        'templates' => [
            2001 => [
                0 => 'TPL_2001_0',
                8 => 'TPL_GHOST_8',
            ],
        ],
    ];

    app(DeviceCommandService::class)->clearCommands();

    $this->artisan('biometrics:sync-missing', [
        'device_sn' => 'DELTA_SN_002',
        '--no-clean' => true,
    ])->assertExitCode(0);

    $cmds = app(DeviceCommandService::class)->getAllCommands('DELTA_SN_002');
    expect($cmds)->toHaveCount(0);
});

test('supports --dry-run without queueing any commands', function () {
    Devices::create([
        'device_name' => 'ER Terminal',
        'serial_number' => 'DELTA_SN_003',
        'ip_address' => '192.168.10.52',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create([
        'biometric_id' => 3001,
        'name' => 'Dry Run User',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '0', 'Size' => '100', 'Valid' => '1', 'Template' => 'TPL_3001_0'],
        ]),
    ]);

    FakeSyncMissingBiometricsCommand::$snapshotsBySn['DELTA_SN_003'] = [
        'users' => [],
        'templates' => [],
    ];

    app(DeviceCommandService::class)->clearCommands();

    $this->artisan('biometrics:sync-missing', [
        'device_sn' => 'DELTA_SN_003',
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('DRY-RUN MODE')
        ->expectsOutputToContain('2 command(s) would be queued')
        ->assertExitCode(0);

    $cmds = app(DeviceCommandService::class)->getAllCommands('DELTA_SN_003');
    expect($cmds)->toHaveCount(0);
});

test('skips offline devices and continues syncing online devices with --all-devices', function () {
    Devices::create([
        'device_name' => 'Offline Terminal',
        'serial_number' => 'OFFLINE_SN',
        'ip_address' => '192.168.10.60',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Devices::create([
        'device_name' => 'Online Terminal',
        'serial_number' => 'ONLINE_SN',
        'ip_address' => '192.168.10.61',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create([
        'biometric_id' => 4001,
        'name' => 'Multi Device User',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '0', 'Size' => '100', 'Valid' => '1', 'Template' => 'TPL_4001_0'],
        ]),
    ]);

    FakeSyncMissingBiometricsCommand::$snapshotsBySn['OFFLINE_SN'] = null;
    FakeSyncMissingBiometricsCommand::$snapshotsBySn['ONLINE_SN'] = [
        'users' => [],
        'templates' => [],
    ];

    app(DeviceCommandService::class)->clearCommands();

    $this->artisan('biometrics:sync-missing', ['--all-devices' => true])
        ->expectsOutputToContain('OFFLINE / SKIPPED')
        ->assertExitCode(0);

    $commandService = app(DeviceCommandService::class);
    expect($commandService->getAllCommands('OFFLINE_SN'))->toHaveCount(0);
    expect($commandService->getAllCommands('ONLINE_SN'))->toHaveCount(2);
});

test('blocks HRBLIZ send-only device in both command and CommandRunnerController', function () {
    $hrbliz = Devices::create([
        'device_name' => 'HRBLIZ Send-Only',
        'serial_number' => 'HRB_SN_001',
        'ip_address' => '192.168.10.70',
        'is_active' => 1,
        'is_hrbliz' => 1,
        'receiver_by_default' => 0,
    ]);

    $this->artisan('biometrics:sync-missing', ['device_sn' => 'HRB_SN_001'])
        ->assertExitCode(1);

    $response = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-missing',
        'device_target' => $hrbliz->id,
    ]);

    $response->assertStatus(422)
        ->assertJson(['success' => false]);
});

test('CommandRunnerController exposes biometrics:sync-missing in manifest and executes it', function () {
    $device = Devices::create([
        'device_name' => 'Runner Target',
        'serial_number' => 'RUN_SN_001',
        'ip_address' => '192.168.10.80',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create([
        'biometric_id' => 5001,
        'name' => 'Runner User',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '0', 'Size' => '100', 'Valid' => '1', 'Template' => 'TPL_5001_0'],
        ]),
    ]);

    FakeSyncMissingBiometricsCommand::$snapshotsBySn['RUN_SN_001'] = [
        'users' => [],
        'templates' => [],
    ];

    $manifest = $this->getJson('/api/command-runner/manifest')->assertStatus(200)->json();
    expect($manifest['commands'])->toHaveKey('biometrics:sync-missing');
    expect($manifest['native_multi_pin_commands'])->toContain('biometrics:sync-missing');

    $run = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-missing',
        'device_target' => $device->id,
        'pins' => ['5001'],
        'params' => [
            'dry_run' => true,
            'no_clean' => false,
            'table' => true,
        ],
    ]);

    $run->assertStatus(200)
        ->assertJson(['success' => true]);

    expect($run->json('command'))->toContain('biometrics:sync-missing RUN_SN_001 --pin=5001 --dry-run --table');
    expect($run->json('output'))->toContain('DRY-RUN MODE');
});

test('handles malformed non-UTF-8 device names cleanly without breaking JSON response', function () {
    $device = Devices::create([
        'device_name' => 'Legacy Encoding Terminal',
        'serial_number' => 'UTF8_SN_001',
        'ip_address' => '192.168.10.90',
        'is_active' => 1,
        'receiver_by_default' => 1,
    ]);

    Biometrics::create([
        'biometric_id' => 6001,
        'name' => 'PEÑA, JUAN',
        'privilege' => 0,
        'biometric' => json_encode([
            ['Finger_ID' => '0', 'Size' => '100', 'Valid' => '1', 'Template' => 'TPL_6001_0'],
        ]),
    ]);

    // Raw Windows-1252 byte 0xD1 (Ñ) + truncated multi-byte sequence 0xC3 in device snapshot
    FakeSyncMissingBiometricsCommand::$snapshotsBySn['UTF8_SN_001'] = [
        'users' => [
            6001 => [
                'pin1' => 1,
                'pin2' => 6001,
                'name' => "PE\xD1A, JUA\xC3",
                'privilege' => 0,
                'group' => '1',
                'tz1' => '1',
                'tz2' => '0',
                'tz3' => '0',
            ],
        ],
        'templates' => [
            6001 => [0 => 'TPL_6001_0'],
        ],
    ];

    app(DeviceCommandService::class)->clearCommands();

    $run = $this->postJson('/api/command-runner/run', [
        'command' => 'biometrics:sync-missing',
        'device_target' => $device->id,
        'params' => [
            'dry_run' => true,
            'no_clean' => true,
            'table' => true,
        ],
    ]);

    $run->assertStatus(200)
        ->assertJson(['success' => true]);

    expect($run->json('output'))->toContain('6001');
});
