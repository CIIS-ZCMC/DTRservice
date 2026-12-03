<?php

namespace Tests\Feature;

use App\Models\Biometrics;
use App\Models\DeviceLogs;
use App\Models\DeviceLogsHrbliz;
use App\Models\Devices;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HrblizSelectivePunchTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureTablesExist();

        config([
            'zkteco.forward_enabled' => true,
            'zkteco.host' => 'http://192.168.9.243:8080',
            'zkteco.timeout' => 3,
            'zkteco.device_sn' => 'RKQ4242300018',
            'zkteco.batch_size' => 50,
            'zkteco.device_ids' => '27', // intentionally restrictive to verify selective push bypasses it
            'zkteco.use_hrbliz_id' => true,
            'zkteco.strict_hrbliz_status' => true,
        ]);
    }

    protected function ensureTablesExist(): void
    {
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
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('device_logs')) {
            Schema::create('device_logs', function (Blueprint $table) {
                $table->id();
                $table->string('biometric_id', 191);
                $table->string('name', 191)->nullable();
                $table->date('dtr_date');
                $table->dateTime('date_time');
                $table->integer('status');
                $table->integer('is_Shifting')->default(0);
                $table->text('schedule')->nullable();
                $table->integer('active')->default(1);
                $table->string('device_name', 200)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('device_logs_hrbliz')) {
            Schema::create('device_logs_hrbliz', function (Blueprint $table) {
                $table->id();
                $table->string('biometric_id', 191);
                $table->string('name', 191)->nullable();
                $table->date('dtr_date');
                $table->dateTime('date_time');
                $table->integer('status');
                $table->integer('is_Shifting')->default(0);
                $table->text('schedule')->nullable();
                $table->integer('active')->default(1);
                $table->string('device_name', 200)->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_hrbliz_punch_page_renders_successfully(): void
    {
        $response = $this->get('/hrbliz-punch');

        $response->assertStatus(200);
        $response->assertSee('Push Selected UMIS Logs to HRBLIZ');
        $response->assertSee('http://192.168.9.243:8080/api/punches');
    }

    public function test_health_endpoint_reports_hrbliz_server_status(): void
    {
        Http::fake([
            'http://192.168.9.243:8080/api/punches' => Http::response([
                'status' => 'online',
                'today_punches' => 42,
            ], 200),
        ]);

        $response = $this->getJson('/hrbliz-punch/health');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'host' => 'http://192.168.9.243:8080',
                'forward_enabled' => true,
            ]);
    }

    public function test_employee_search_matches_name_umis_pin_and_hrbliz_pin(): void
    {
        Biometrics::withoutEvents(function () {
            Biometrics::create([
                'biometric_id' => 99493,
                'hrbliz_biometric_id' => 95180,
                'name' => 'Dela Cruz, Juan M.',
                'privilege' => 0,
            ]);

            Biometrics::create([
                'biometric_id' => 99494,
                'hrbliz_biometric_id' => null,
                'name' => 'Santos, Maria',
                'privilege' => 0,
            ]);
        });

        // Search by HRBLIZ PIN
        $resByHrb = $this->getJson('/hrbliz-punch/employees?q=95180');
        $resByHrb->assertOk()
            ->assertJsonPath('data.0.biometric_id', '99493')
            ->assertJsonPath('data.0.hrbliz_biometric_id', '95180')
            ->assertJsonPath('data.0.is_mapped', true);

        // Search unmapped user by UMIS PIN
        $resUnmapped = $this->getJson('/hrbliz-punch/employees?q=99494');
        $resUnmapped->assertOk()
            ->assertJsonPath('data.0.biometric_id', '99494')
            ->assertJsonPath('data.0.hrbliz_biometric_id', null)
            ->assertJsonPath('data.0.is_mapped', false);
    }

    public function test_fetch_logs_loads_umis_logs_bypasses_device_filter_and_classifies_status(): void
    {
        Devices::create([
            'device_name' => 'UMIS_MAIN_LOBBY_TEST',
            'serial_number' => 'SN_UMIS_LOBBY_01',
            'ip_address' => '192.168.9.101',
            'is_active' => true,
            'is_hrbliz' => false,
        ]);

        Biometrics::withoutEvents(function () {
            Biometrics::create([
                'biometric_id' => 99501,
                'hrbliz_biometric_id' => 96501,
                'name' => 'Reyes, Jose',
                'privilege' => 0,
            ]);
        });

        DeviceLogs::create([
            'biometric_id' => '99501',
            'name' => 'Jose Reyes',
            'dtr_date' => '2026-12-01',
            'date_time' => '2026-12-01 07:55:00',
            'status' => 255,
            'device_name' => 'UMIS_MAIN_LOBBY_TEST',
        ]);

        DeviceLogs::create([
            'biometric_id' => '99501',
            'name' => 'Jose Reyes',
            'dtr_date' => '2026-12-01',
            'date_time' => '2026-12-01 17:05:00',
            'status' => 255,
            'device_name' => 'UNKNOWN_CLOCK_TEST',
        ]);

        DeviceLogsHrbliz::create([
            'biometric_id' => '99501',
            'name' => 'Jose Reyes',
            'dtr_date' => '2026-12-01',
            'date_time' => '2026-12-01 12:02:00',
            'status' => 255,
            'device_name' => 'HRBLIZ_CLOCK_TEST',
        ]);

        // Default: standard device_logs only
        $resDefault = $this->postJson('/hrbliz-punch/logs', [
            'biometric_ids' => ['99501'],
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-01',
            'include_hrbliz_logs' => false,
        ]);

        $resDefault->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.hrbliz_biometric_id', '96501')
            ->assertJsonPath('data.0.resolved_status', 0)
            ->assertJsonPath('data.0.resolved_device_sn', 'SN_UMIS_LOBBY_01')
            ->assertJsonPath('data.1.resolved_status', 1)
            ->assertJsonPath('data.1.resolved_device_sn', 'RKQ4242300018');

        // With include_hrbliz_logs = true
        $resWithHrbliz = $this->postJson('/hrbliz-punch/logs', [
            'biometric_ids' => ['99501'],
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-01',
            'include_hrbliz_logs' => true,
        ]);

        $resWithHrbliz->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_push_logs_sends_mapped_pin_honors_status_override_and_skips_unmapped_by_default(): void
    {
        Devices::create([
            'device_name' => 'UMIS_ER_DOOR_TEST',
            'serial_number' => 'SN_ER_DOOR_99',
            'ip_address' => '192.168.9.102',
            'is_active' => true,
            'is_hrbliz' => false,
        ]);

        Biometrics::withoutEvents(function () {
            Biometrics::create([
                'biometric_id' => 99601,
                'hrbliz_biometric_id' => 97601,
                'name' => 'Mapped User',
                'privilege' => 0,
            ]);

            Biometrics::create([
                'biometric_id' => 99602,
                'hrbliz_biometric_id' => null,
                'name' => 'Unmapped User',
                'privilege' => 0,
            ]);
        });

        Http::fake([
            'http://192.168.9.243:8080/api/punches' => Http::response([
                'success' => true,
                'inserted_count' => 1,
                'skipped_count' => 0,
            ], 200),
        ]);

        $beforeDeviceLogsCount = DeviceLogs::count();
        $beforeHrblizLogsCount = DeviceLogsHrbliz::count();

        $response = $this->postJson('/hrbliz-punch/push', [
            'allow_unmapped_fallback' => false,
            'device_sn_override' => null,
            'items' => [
                [
                    'row_key' => 'device_logs:101',
                    'biometric_id' => '99601',
                    'date_time' => '2026-12-01 08:05:00',
                    'status' => 1, // operator manually overrode to Check-Out
                    'device_name' => 'UMIS_ER_DOOR_TEST',
                    'device_sn' => 'SN_ER_DOOR_99',
                ],
                [
                    'row_key' => 'device_logs:102',
                    'biometric_id' => '99602',
                    'date_time' => '2026-12-01 08:10:00',
                    'status' => 0,
                    'device_name' => 'UMIS_ER_DOOR_TEST',
                    'device_sn' => 'SN_ER_DOOR_99',
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'total_selected' => 2,
                'total_sent' => 1,
                'inserted' => 1,
                'skipped_duplicates' => 0,
                'skipped_unmapped_count' => 1,
                'pushed_keys' => ['device_logs:101'],
            ]);

        // Ensure NO local UMIS/HRBLIZ tables were written to
        $this->assertSame($beforeDeviceLogsCount, DeviceLogs::count());
        $this->assertSame($beforeHrblizLogsCount, DeviceLogsHrbliz::count());

        // Verify exact payload posted to :8080/api/punches
        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'http://192.168.9.243:8080/api/punches') {
                return false;
            }
            $body = $request->data();
            return count($body) === 1
                && $body[0]['pin'] === '97601'
                && $body[0]['time'] === '2026-12-01 08:05:00'
                && $body[0]['status'] === 1
                && $body[0]['device_sn'] === 'SN_ER_DOOR_99';
        });
    }

    public function test_push_logs_allows_unmapped_fallback_and_device_sn_override_when_enabled(): void
    {
        Biometrics::withoutEvents(function () {
            Biometrics::create([
                'biometric_id' => 99702,
                'hrbliz_biometric_id' => null,
                'name' => 'Fallback User',
                'privilege' => 0,
            ]);
        });

        Http::fake([
            'http://192.168.9.243:8080/api/punches' => Http::response([
                'success' => true,
                'inserted_count' => 1,
                'skipped_count' => 0,
            ], 200),
        ]);

        $response = $this->postJson('/hrbliz-punch/push', [
            'allow_unmapped_fallback' => true,
            'device_sn_override' => 'RKQ4242300018',
            'items' => [
                [
                    'row_key' => 'device_logs:201',
                    'biometric_id' => '99702',
                    'date_time' => '2026-12-01 17:00:00',
                    'status' => 1,
                    'device_name' => 'SOME_OTHER_DEVICE',
                    'device_sn' => 'OLD_SN_123',
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'total_sent' => 1,
                'inserted' => 1,
                'skipped_unmapped_count' => 0,
            ]);

        Http::assertSent(function (Request $request) {
            $body = $request->data();
            return count($body) === 1
                && $body[0]['pin'] === '99702'
                && $body[0]['device_sn'] === 'RKQ4242300018'
                && $body[0]['status'] === 1;
        });
    }
}
