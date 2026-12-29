<?php

namespace App\Http\Controllers;

use App\Models\Biometrics;
use App\Models\Devices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\BufferedOutput;

class CommandRunnerController extends Controller
{
    /**
     * Allowed commands whitelist with execution configuration
     */
    protected const ALLOWED_COMMANDS = [
        'biometrics:sync-device' => [
            'name' => 'biometrics:sync-device',
            'title' => 'Sync Biometrics to Device',
            'category' => 'Biometrics & Provisioning',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Provision employee profile(s) and enrolled fingerprint templates from database to target terminal(s).',
            'pin_requirement' => 'optional',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'normal',
        ],
        'biometrics:sync-missing' => [
            'name' => 'biometrics:sync-missing',
            'title' => 'Sync Missing Data to Device (Live Diff)',
            'category' => 'Biometrics & Provisioning',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Inspect physical terminal(s) via TAD/SOAP and push only missing users, missing/changed templates, profile fixes, and ghost slot cleanups from database.',
            'pin_requirement' => 'optional',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'normal',
        ],
        'biometrics:check-device' => [
            'name' => 'biometrics:check-device',
            'title' => 'Check Live Enrolled Fingers & Auto-Fix',
            'category' => 'Diagnostics & Verification',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Inspect physical terminal memory via TAD/SOAP in real time for slots 0-9 and optionally auto-fix or purge ghosts.',
            'pin_requirement' => 'required',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'notice',
        ],
        'biometrics:check-device-match' => [
            'name' => 'biometrics:check-device-match',
            'title' => 'Check Device Template Matches',
            'category' => 'Diagnostics & Verification',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Inspect physical terminal memory to detect identical templates matching other employee PINs.',
            'pin_requirement' => 'required',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'notice',
        ],
        'biometrics:find-duplicates' => [
            'name' => 'biometrics:find-duplicates',
            'title' => 'Find Duplicate Biometrics in DB',
            'category' => 'Diagnostics & Verification',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Audit central database for identical/duplicate fingerprint templates against a PIN or across all employees.',
            'pin_requirement' => 'optional',
            'device_requirement' => 'none',
            'danger_level' => 'safe',
        ],
        'biometrics:command-status' => [
            'name' => 'biometrics:command-status',
            'title' => 'Command Queue & Sync Status',
            'category' => 'Queue & Monitoring',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'View real-time execution counts and sync status of queued biometric commands.',
            'pin_requirement' => 'optional',
            'device_requirement' => 'optional',
            'danger_level' => 'safe',
        ],
        'biometrics:clear-queue' => [
            'name' => 'biometrics:clear-queue',
            'title' => 'Clear Biometric Queue',
            'category' => 'Queue & Monitoring',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Instantly cancel and purge all pending commands across all queue files. Terminals stop receiving commands.',
            'pin_requirement' => 'none',
            'device_requirement' => 'none',
            'danger_level' => 'warning',
        ],
        'biometrics:delete-user' => [
            'name' => 'biometrics:delete-user',
            'title' => 'Delete User Profile from Devices',
            'category' => 'User & Template Deletion',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Purge user profile and all fingerprint templates from target device(s) via direct TAD/SOAP, and optionally central database.',
            'pin_requirement' => 'required',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'danger',
        ],
        'app:biometric-delete' => [
            'name' => 'app:biometric-delete',
            'title' => 'Bulk Biometric Delete (UMIS Direct TAD)',
            'category' => 'User & Template Deletion',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Directly connect to device(s) via TAD/SOAP to delete user biometrics in bulk.',
            'pin_requirement' => 'required',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'danger',
        ],
        'biometrics:delete-finger' => [
            'name' => 'biometrics:delete-finger',
            'title' => 'Delete Specific Fingerprint (Slot 0-9)',
            'category' => 'User & Template Deletion',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Delete a specific enrolled finger slot from database and dispatch deletion commands to all active devices.',
            'pin_requirement' => 'required',
            'device_requirement' => 'none',
            'danger_level' => 'warning',
        ],
        'biometrics:import-from-logs' => [
            'name' => 'biometrics:import-from-logs',
            'title' => 'Import Templates from Raw Logs',
            'category' => 'Log Recovery & Pull',
            'guide' => 'NEW_DEVICE_GUIDE.md',
            'description' => 'Scan device logs to recover dropped fingerprint templates into the biometrics table and sync to devices.',
            'pin_requirement' => 'optional',
            'device_requirement' => 'none',
            'danger_level' => 'normal',
        ],
        'devices:pull-logs' => [
            'name' => 'devices:pull-logs',
            'title' => 'Pull or Resend Attendance Logs',
            'category' => 'Log Recovery & Pull',
            'guide' => 'MANUAL_DEVICE_LOG_PULLING_GUIDE.md',
            'description' => 'Pull attendance logs directly over SOAP (port 80) or queue ADMS HTTP push resend commands.',
            'pin_requirement' => 'optional',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'normal',
        ],
        'devices:clear-logs' => [
            'name' => 'devices:clear-logs',
            'title' => 'Clear Terminal Attendance Logs',
            'category' => 'Maintenance & Pruning',
            'guide' => 'MANUAL_DEVICE_LOG_PULLING_GUIDE.md',
            'description' => 'Safely clear attendance buffer from physical biometric devices with zero-data-loss pre-sync verification.',
            'pin_requirement' => 'none',
            'device_requirement' => 'device_or_all',
            'danger_level' => 'danger',
        ],
        'device-logs:prune' => [
            'name' => 'device-logs:prune',
            'title' => 'Prune Database Attendance Logs',
            'category' => 'Maintenance & Pruning',
            'guide' => 'MANUAL_DEVICE_LOG_PULLING_GUIDE.md',
            'description' => 'Delete historical attendance records from MySQL database older than specified days (default 365 days).',
            'pin_requirement' => 'none',
            'device_requirement' => 'none',
            'danger_level' => 'danger',
        ],
        'logs:fix-hrbliz-unknown' => [
            'name' => 'logs:fix-hrbliz-unknown',
            'title' => 'Fix Unknown / Raw HRBLIZ Device Logs',
            'category' => 'Log Recovery & Pull',
            'guide' => 'MANUAL_DEVICE_LOG_PULLING_GUIDE.md',
            'description' => 'Backfill Unknown or raw HRBLIZ biometric IDs in device_logs_hrbliz and device_logs to canonical biometric_id and employee name using biometrics mappings.',
            'pin_requirement' => 'none',
            'device_requirement' => 'none',
            'danger_level' => 'safe',
        ],
    ];

    /**
     * Get manifest of supported commands and devices for GUI initialization
     */
    public function getManifest(): JsonResponse
    {
        $columns = ['id', 'device_name', 'serial_number', 'ip_address', 'is_active', 'is_registration', 'for_attendance'];
        if (Schema::hasColumn('devices', 'is_hrbliz')) {
            $columns[] = 'is_hrbliz';
        }
        if (Schema::hasColumn('devices', 'receiver_by_default')) {
            $columns[] = 'receiver_by_default';
        }

        $devices = Devices::select($columns)
            ->orderBy('is_active', 'desc')
            ->orderBy('device_name', 'asc')
            ->get()
            ->map(function (Devices $device) {
                $canReceiveSync = method_exists($device, 'canReceiveSync')
                    ? $device->canReceiveSync()
                    : (bool)($device->receiver_by_default ?? true);

                return [
                    'id' => $device->id,
                    'device_name' => $device->device_name,
                    'serial_number' => $device->serial_number,
                    'ip_address' => $device->ip_address,
                    'is_active' => (bool)$device->is_active,
                    'is_registration' => (bool)$device->is_registration,
                    'for_attendance' => (bool)$device->for_attendance,
                    'is_hrbliz' => (bool)($device->is_hrbliz ?? false),
                    'receiver_by_default' => $canReceiveSync,
                    'can_receive_sync' => $canReceiveSync,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'commands' => self::ALLOWED_COMMANDS,
            'native_multi_pin_commands' => self::NATIVE_MULTI_PIN_COMMANDS,
            'devices' => $devices,
            'finger_names' => Biometrics::FINGER_NAMES,
        ]);
    }

    /**
     * Commands that natively accept multiple PINs in a single Artisan invocation.
     */
    protected const NATIVE_MULTI_PIN_COMMANDS = [
        'biometrics:sync-device',
        'biometrics:sync-missing',
        'biometrics:delete-user',
        'app:biometric-delete',
    ];

    /**
     * Search enrolled employees by PIN or name for multi-select picker
     */
    public function searchEmployees(Request $request): JsonResponse
    {
        $q = trim((string)$request->query('q', ''));
        $pinsRaw = trim((string)$request->query('pins', ''));
        $limit = max(1, min(200, (int)$request->query('limit', 30)));

        $hasHrblizId = Schema::hasColumn('biometrics', 'hrbliz_biometric_id');
        $columns = ['id', 'biometric_id', 'name'];
        if ($hasHrblizId) {
            $columns[] = 'hrbliz_biometric_id';
        }

        $query = Biometrics::select($columns);

        if ($pinsRaw !== '') {
            $pinTokens = preg_split('/[\s,;]+/', $pinsRaw, -1, PREG_SPLIT_NO_EMPTY);
            $validPins = array_values(array_unique(array_filter(
                array_map(static fn ($p) => ctype_digit((string)$p) && (int)$p > 0 ? (int)$p : null, $pinTokens),
                static fn ($v) => $v !== null
            )));
            $validPins = array_slice($validPins, 0, 200);

            if (empty($validPins)) {
                return response()->json([
                    'success' => true,
                    'employees' => [],
                    'total' => 0,
                ]);
            }

            $query->whereIn('biometric_id', $validPins);
            $limit = max($limit, count($validPins));
        } elseif ($q !== '') {
            $query->where(function ($sub) use ($q, $hasHrblizId) {
                $sub->where('biometric_id', 'LIKE', "{$q}%")
                    ->orWhere('name', 'LIKE', "%{$q}%");
                if ($hasHrblizId) {
                    $sub->orWhere('hrbliz_biometric_id', 'LIKE', "{$q}%");
                }
            });
        }

        $total = (clone $query)->count();

        if ($q !== '' && ctype_digit($q)) {
            $query->orderByRaw('CASE WHEN biometric_id = ? THEN 0 ELSE 1 END', [(int)$q]);
        }

        $results = $query->orderBy('biometric_id', 'asc')
            ->limit($limit)
            ->get();

        $employees = $results->map(function ($b) use ($hasHrblizId) {
            $row = [
                'biometric_id' => (string)$b->biometric_id,
                'name' => $b->name ?: 'Employee #' . $b->biometric_id,
            ];
            if ($hasHrblizId && !empty($b->hrbliz_biometric_id)) {
                $row['hrbliz_biometric_id'] = (string)$b->hrbliz_biometric_id;
            }
            return $row;
        });

        return response()->json([
            'success' => true,
            'employees' => $employees,
            'total' => $total,
        ]);
    }

    /**
     * Execute a whitelisted Artisan command and capture output
     */
    public function runCommand(Request $request): JsonResponse
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '2048M');

        $commandKey = (string)$request->input('command');

        if (!isset(self::ALLOWED_COMMANDS[$commandKey])) {
            return response()->json([
                'success' => false,
                'message' => "Unauthorized or unknown command: [{$commandKey}]. Only registered guide commands are permitted.",
            ], 422);
        }

        $commandConfig = self::ALLOWED_COMMANDS[$commandKey];
        $params = $request->input('params', []);

        // Resolve device target(s) - supports single device_target ('all' or ID) and multi-select device_targets ([id1, id2, ...])
        $rawTargets = $request->input('device_targets');
        $deviceTarget = $request->input('device_target', 'all');
        $targetDevices = []; // array of Devices models when specific devices are targeted
        $isAllDevices = false;

        if (is_array($rawTargets) && count($rawTargets) > 0 && !in_array('all', $rawTargets, true)) {
            $deviceIds = array_values(array_unique(array_filter(
                array_map(fn($v) => is_numeric($v) ? (int)$v : null, $rawTargets),
                fn($v) => $v !== null && $v > 0
            )));

            if (empty($deviceIds)) {
                $isAllDevices = true;
            } else {
                $foundDevices = Devices::whereIn('id', $deviceIds)->get()->keyBy('id');
                foreach ($deviceIds as $devId) {
                    if (!$foundDevices->has($devId)) {
                        return response()->json([
                            'success' => false,
                            'message' => "Device with ID {$devId} not found in database.",
                        ], 404);
                    }
                    $targetDevices[] = $foundDevices->get($devId);
                }
            }
        } elseif ($deviceTarget !== 'all' && is_numeric($deviceTarget)) {
            $device = Devices::find((int)$deviceTarget);
            if (!$device) {
                return response()->json([
                    'success' => false,
                    'message' => "Device with ID {$deviceTarget} not found in database.",
                ], 404);
            }
            $targetDevices[] = $device;
        } else {
            $isAllDevices = true;
        }

        // Enforce HRBLIZ send-only protection across every targeted device
        $restrictedCommands = [
            'biometrics:sync-device',
            'biometrics:sync-missing',
            'biometrics:check-device',
            'biometrics:check-device-match',
            'biometrics:delete-user',
            'app:biometric-delete',
            'devices:clear-logs',
        ];
        if (in_array($commandKey, $restrictedCommands, true)) {
            foreach ($targetDevices as $dev) {
                $canReceiveSync = method_exists($dev, 'canReceiveSync')
                    ? $dev->canReceiveSync()
                    : (bool)$dev->receiver_by_default;

                if ((bool)$dev->is_hrbliz && !$canReceiveSync) {
                    return response()->json([
                        'success' => false,
                        'message' => "Prohibited operation: Device [{$dev->device_name}] is an HRBLIZ device (read-only attendance sender). Updating, modifying, syncing, or deleting data on this device is not permitted.",
                    ], 422);
                }
            }
        }

        // Resolve PIN target(s) - supports single `pin` (numeric or comma/space-separated) and multi-select `pins` ([pin1, pin2, ...])
        $rawPins = $request->input('pins');
        $rawSinglePin = $request->input('pin');
        $pinCandidates = [];

        if (is_array($rawPins) && count($rawPins) > 0) {
            foreach ($rawPins as $val) {
                if (is_scalar($val)) {
                    foreach (preg_split('/[\s,;]+/', trim((string)$val)) as $part) {
                        if ($part !== '') {
                            $pinCandidates[] = $part;
                        }
                    }
                }
            }
        } elseif ($rawSinglePin !== null && $rawSinglePin !== '') {
            foreach (preg_split('/[\s,;]+/', trim((string)$rawSinglePin)) as $part) {
                if ($part !== '') {
                    $pinCandidates[] = $part;
                }
            }
        }

        $targetPins = [];
        if ($commandConfig['pin_requirement'] !== 'none') {
            foreach ($pinCandidates as $candidate) {
                if (!ctype_digit((string)$candidate) || (int)$candidate <= 0) {
                    return response()->json([
                        'success' => false,
                        'message' => "Invalid Biometric PIN: [{$candidate}]. PINs must be positive numeric values.",
                    ], 422);
                }
                $pinInt = (int)$candidate;
                if (!in_array($pinInt, $targetPins, true)) {
                    $targetPins[] = $pinInt;
                }
            }
        }

        if ($commandConfig['pin_requirement'] === 'required' && empty($targetPins)) {
            return response()->json([
                'success' => false,
                'message' => "Command [{$commandKey}] requires at least one valid Employee Biometric PIN.",
            ], 422);
        }

        // Determine execution devices: single run (all devices or command with no device target) vs per-device runs
        $executionDevices = ($commandConfig['device_requirement'] === 'none' || $isAllDevices || empty($targetDevices))
            ? [null]
            : $targetDevices;

        // Determine PIN batches: commands with native multi-PIN support receive all PINs at once;
        // single-PIN commands execute once per selected PIN.
        if (empty($targetPins)) {
            $executionPinBatches = [[]];
        } elseif (in_array($commandKey, self::NATIVE_MULTI_PIN_COMMANDS, true)) {
            $executionPinBatches = [$targetPins];
        } else {
            $executionPinBatches = array_map(fn(int $p) => [$p], $targetPins);
        }

        $jobs = [];
        foreach ($executionDevices as $targetDev) {
            foreach ($executionPinBatches as $pinBatch) {
                $jobs[] = [
                    'device' => $targetDev,
                    'pins' => $pinBatch,
                ];
            }
        }

        // Resolve employee names for crisp multi-run console headers
        $pinNameMap = [];
        if (!empty($targetPins) && Schema::hasTable('biometrics')) {
            $hasHrblizId = Schema::hasColumn('biometrics', 'hrbliz_biometric_id');
            $bioCols = ['biometric_id', 'name'];
            if ($hasHrblizId) {
                $bioCols[] = 'hrbliz_biometric_id';
            }
            $bios = Biometrics::select($bioCols)
                ->where(function ($q) use ($targetPins, $hasHrblizId) {
                    $q->whereIn('biometric_id', $targetPins);
                    if ($hasHrblizId) {
                        $q->orWhereIn('hrbliz_biometric_id', $targetPins);
                    }
                })
                ->get();

            foreach ($bios as $bio) {
                if ($bio->biometric_id) {
                    $pinNameMap[(int)$bio->biometric_id] = $bio->name ?: ('PIN #' . $bio->biometric_id);
                }
                if ($hasHrblizId && $bio->hrbliz_biometric_id) {
                    $pinNameMap[(int)$bio->hrbliz_biometric_id] = $bio->name ?: ('PIN #' . $bio->hrbliz_biometric_id);
                }
            }
        }

        $totalJobs = count($jobs);
        $isMultiRun = $totalJobs > 1;
        $startTime = microtime(true);
        $cliStrings = [];
        $outputChunks = [];
        $overallExitCode = 0;

        try {
            foreach ($jobs as $idx => $job) {
                $targetDev = $job['device'];
                $pinBatch = $job['pins'];
                $mode = $targetDev === null ? 'all' : 'single';
                $artisanParams = $this->buildArtisanParams($commandKey, $mode, $targetDev, $pinBatch, $params);
                $cliString = $this->buildCliString($commandKey, $artisanParams);
                $cliStrings[] = "php artisan {$cliString}";

                $outputBuffer = new BufferedOutput();
                Log::info("CommandRunner executing: php artisan {$cliString}");
                $exitCode = Artisan::call($commandKey, $artisanParams, $outputBuffer);
                $outputText = $outputBuffer->fetch();

                if ($exitCode !== 0 && $overallExitCode === 0) {
                    $overallExitCode = $exitCode;
                }

                if ($isMultiRun) {
                    $num = $idx + 1;
                    $statusLabel = $exitCode === 0 ? 'OK' : "EXIT {$exitCode}";
                    $labelParts = [];

                    if ($targetDev !== null) {
                        $snLabel = $targetDev->serial_number ?: 'No SN';
                        $ipLabel = $targetDev->ip_address ?: 'No IP';
                        $labelParts[] = "{$targetDev->device_name} ({$ipLabel} | SN: {$snLabel})";
                    } elseif ($commandConfig['device_requirement'] !== 'none') {
                        $labelParts[] = 'All Active Devices';
                    }

                    if (!empty($pinBatch)) {
                        if (count($pinBatch) === 1) {
                            $p = $pinBatch[0];
                            $empName = $pinNameMap[$p] ?? null;
                            $labelParts[] = $empName ? "PIN {$p} ({$empName})" : "PIN {$p}";
                        } else {
                            $preview = implode(', ', array_slice($pinBatch, 0, 5));
                            if (count($pinBatch) > 5) {
                                $preview .= ', +' . (count($pinBatch) - 5) . ' more';
                            }
                            $labelParts[] = count($pinBatch) . " User(s): {$preview}";
                        }
                    }

                    $scopeLabel = implode(' • ', $labelParts);
                    $header = str_repeat('=', 72) . "\n"
                        . "[{$num}/{$totalJobs}] {$scopeLabel} [{$statusLabel}]\n"
                        . "$ php artisan {$cliString}\n"
                        . str_repeat('=', 72) . "\n";
                    $outputChunks[] = $header . ($outputText ?: '(Command completed with no terminal output)');
                } else {
                    $outputChunks[] = $outputText ?: '(Command completed with no terminal output)';
                }
            }

            $duration = round(microtime(true) - $startTime, 2);

            $combinedOutput = implode("\n\n", $outputChunks);
            if (!mb_check_encoding($combinedOutput, 'UTF-8')) {
                $combinedOutput = mb_scrub($combinedOutput, 'UTF-8');
            }

            return response()->json([
                'success' => $overallExitCode === 0,
                'exit_code' => $overallExitCode,
                'command' => implode("\n", $cliStrings),
                'output' => $combinedOutput,
                'duration' => "{$duration}s",
                'duration_ms' => (int)($duration * 1000),
                'executed_at' => now()->toDateTimeString(),
                'devices_executed' => count($executionDevices) > 1 ? count($executionDevices) : ($executionDevices[0] ? 1 : null),
                'users_executed' => !empty($targetPins) ? count($targetPins) : null,
                'runs_executed' => $totalJobs,
            ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            $duration = round(microtime(true) - $startTime, 2);
            Log::error("CommandRunner error executing [{$commandKey}]: " . $e->getMessage());

            return response()->json([
                'success' => false,
                'exit_code' => 1,
                'command' => implode("\n", $cliStrings) ?: "php artisan {$commandKey}",
                'output' => "FATAL ERROR:\n" . $e->getMessage() . "\n\nStack trace:\n" . $e->getTraceAsString(),
                'duration' => "{$duration}s",
                'duration_ms' => (int)($duration * 1000),
                'executed_at' => now()->toDateTimeString(),
            ], 500);
        }
    }

    /**
     * Build Artisan arguments and options for a single command invocation.
     *
     * @param array<int, int> $pins
     */
    protected function buildArtisanParams(
        string $commandKey,
        string $deviceTarget,
        ?Devices $device,
        array $pins,
        array $params
    ): array {
        $artisanParams = [];
        $firstPin = $pins[0] ?? null;
        $commaPins = !empty($pins) ? implode(',', array_map('strval', $pins)) : null;

        switch ($commandKey) {
            case 'biometrics:sync-device':
                if ($deviceTarget === 'all') {
                    $artisanParams['--all-devices'] = true;
                } elseif ($device) {
                    $artisanParams['device_sn'] = $device->serial_number;
                } else {
                    throw new \InvalidArgumentException('Target device or --all-devices is required.');
                }

                if ($commaPins !== null) {
                    $artisanParams['--pin'] = $commaPins;
                }

                if (!empty($params['no_clean'])) {
                    $artisanParams['--no-clean'] = true;
                }

                if (!empty($params['table'])) {
                    $artisanParams['--table'] = true;
                }
                break;

            case 'biometrics:sync-missing':
                if ($deviceTarget === 'all') {
                    $artisanParams['--all-devices'] = true;
                } elseif ($device) {
                    $artisanParams['device_sn'] = $device->serial_number;
                } else {
                    throw new \InvalidArgumentException('Target device or --all-devices is required.');
                }

                if ($commaPins !== null) {
                    $artisanParams['--pin'] = $commaPins;
                }

                if (!empty($params['dry_run'])) {
                    $artisanParams['--dry-run'] = true;
                }

                if (!empty($params['no_clean'])) {
                    $artisanParams['--no-clean'] = true;
                }

                if (!empty($params['table'])) {
                    $artisanParams['--table'] = true;
                }

                if (!empty($params['timeout'])) {
                    $artisanParams['--timeout'] = max(1, min(30, (int)$params['timeout']));
                }
                break;

            case 'biometrics:check-device':
                $artisanParams['pin'] = (string)$firstPin;

                if ($deviceTarget === 'all') {
                    $artisanParams['--all-devices'] = true;
                } elseif ($device) {
                    $artisanParams['device_sn'] = $device->serial_number;
                } else {
                    throw new \InvalidArgumentException('Target device or --all-devices is required.');
                }

                $mode = $params['mode'] ?? 'inspect';
                if ($mode === 'fix') {
                    $artisanParams['--fix'] = true;
                    $artisanParams['--force'] = true;
                } elseif ($mode === 'clean') {
                    $artisanParams['--clean'] = true;
                    $artisanParams['--force'] = true;
                }
                break;

            case 'biometrics:check-device-match':
                $artisanParams['pin'] = (string)$firstPin;

                if ($deviceTarget === 'all') {
                    $artisanParams['--all-devices'] = true;
                } elseif ($device) {
                    $artisanParams['device_sn'] = $device->serial_number;
                } else {
                    throw new \InvalidArgumentException('Target device or --all-devices is required.');
                }

                if (!empty($params['compare_pin'])) {
                    $artisanParams['--compare-pin'] = (int)$params['compare_pin'];
                }

                if (!empty($params['clean'])) {
                    $artisanParams['--clean'] = true;
                    $artisanParams['--force'] = true;
                }

                if (!empty($params['db_only'])) {
                    $artisanParams['--db-only'] = true;
                }
                break;

            case 'biometrics:find-duplicates':
                if ($firstPin !== null) {
                    $artisanParams['pin'] = (string)$firstPin;
                } else {
                    $artisanParams['--all'] = true;
                }
                break;

            case 'biometrics:command-status':
                if ($device) {
                    $artisanParams['--device'] = $device->serial_number;
                }
                if ($firstPin !== null) {
                    $artisanParams['--pin'] = (string)$firstPin;
                }
                if (!empty($params['status'])) {
                    $artisanParams['--status'] = strtoupper($params['status']);
                }
                if (!empty($params['limit'])) {
                    $artisanParams['--limit'] = (int)$params['limit'];
                } else {
                    $artisanParams['--limit'] = 50;
                }
                break;

            case 'biometrics:clear-queue':
                // No parameters required
                break;

            case 'biometrics:delete-user':
                $artisanParams['pin'] = (string)$commaPins;

                if ($deviceTarget === 'all') {
                    $artisanParams['--all-devices'] = true;
                } elseif ($device) {
                    $artisanParams['device_sn'] = $device->serial_number;
                } else {
                    throw new \InvalidArgumentException('Target device or --all-devices is required.');
                }

                if (!empty($params['with_db'])) {
                    $artisanParams['--with-db'] = true;
                }
                break;

            case 'app:biometric-delete':
                if (!empty($pins)) {
                    $artisanParams['pins'] = array_map('strval', $pins);
                }
                if ($deviceTarget === 'all') {
                    $artisanParams['--all-devices'] = true;
                } elseif ($device) {
                    if (!empty($device->ip_address)) {
                        $artisanParams['--ip'] = [$device->ip_address];
                    } else {
                        $artisanParams['--device_sn'] = $device->serial_number;
                    }
                }
                if (!empty($params['with_db'])) {
                    $artisanParams['--with-db'] = true;
                }
                if (!empty($params['test'])) {
                    $artisanParams['--test'] = true;
                }
                break;

            case 'biometrics:delete-finger':
                $artisanParams['pin'] = (string)$firstPin;
                if (!isset($params['fid']) || $params['fid'] === '') {
                    throw new \InvalidArgumentException('Finger ID slot (0-9) is required.');
                }
                $artisanParams['fid'] = (int)$params['fid'];
                break;

            case 'biometrics:import-from-logs':
                if ($firstPin !== null) {
                    $artisanParams['--pin'] = (string)$firstPin;
                }
                if (!empty($params['sync_devices'])) {
                    $artisanParams['--sync-devices'] = true;
                }
                break;

            case 'devices:pull-logs':
                if ($deviceTarget === 'all') {
                    $artisanParams['--all'] = true;
                } elseif ($device) {
                    $artisanParams['device_id'] = $device->id;
                } else {
                    throw new \InvalidArgumentException('Target device or --all is required.');
                }

                if (!empty($params['resend'])) {
                    $artisanParams['--resend'] = true;
                    if (!empty($params['type'])) {
                        $artisanParams['--type'] = $params['type'];
                    }
                }

                if (!empty($params['date'])) {
                    $artisanParams['--date'] = $params['date'];
                } elseif (!empty($params['start_date']) || !empty($params['end_date'])) {
                    if (!empty($params['start_date'])) {
                        $artisanParams['--start-date'] = $params['start_date'];
                    }
                    if (!empty($params['end_date'])) {
                        $artisanParams['--end-date'] = $params['end_date'];
                    }
                }

                if ($firstPin !== null) {
                    $artisanParams['--pin'] = (string)$firstPin;
                }
                break;

            case 'devices:clear-logs':
                if ($deviceTarget === 'all') {
                    $artisanParams['--all'] = true;
                } elseif ($device) {
                    $artisanParams['device_id'] = $device->id;
                } else {
                    throw new \InvalidArgumentException('Target device or --all is required.');
                }

                $artisanParams['--force'] = true; // non-interactive bypass

                if (!empty($params['method'])) {
                    $artisanParams['--method'] = $params['method'];
                }

                if (!empty($params['dry_run'])) {
                    $artisanParams['--dry-run'] = true;
                }

                if (!empty($params['catch_up'])) {
                    $artisanParams['--catch-up'] = true;
                    if (!empty($params['older_than'])) {
                        $artisanParams['--older-than'] = (int)$params['older_than'];
                    }
                }

                if (!empty($params['skip_sync'])) {
                    $artisanParams['--skip-sync'] = true;
                }
                break;

            case 'device-logs:prune':
                $artisanParams['--force'] = true;

                if (!empty($params['older_than'])) {
                    $artisanParams['--older-than'] = (int)$params['older_than'];
                }

                if (!empty($params['dry_run'])) {
                    $artisanParams['--dry-run'] = true;
                }
                break;

            case 'logs:fix-hrbliz-unknown':
                if (!empty($params['date'])) {
                    $artisanParams['--date'] = $params['date'];
                } else {
                    if (!empty($params['from'])) {
                        $artisanParams['--from'] = $params['from'];
                    }
                    if (!empty($params['to'])) {
                        $artisanParams['--to'] = $params['to'];
                    }
                }

                if (!empty($params['table']) && in_array($params['table'], ['all', 'hrbliz', 'standard'], true)) {
                    $artisanParams['--table'] = $params['table'];
                }

                if (!empty($params['dry_run'])) {
                    $artisanParams['--dry-run'] = true;
                }
                break;
        }

        return $artisanParams;
    }

    /**
     * Helper to render human-readable CLI string
     */
    protected function buildCliString(string $command, array $params): string
    {
        $parts = [$command];

        foreach ($params as $key => $val) {
            if (str_starts_with($key, '--')) {
                if ($val === true) {
                    $parts[] = $key;
                } elseif (is_array($val)) {
                    foreach ($val as $subVal) {
                        $parts[] = "{$key}={$subVal}";
                    }
                } elseif ($val !== false && $val !== null && $val !== '') {
                    $parts[] = "{$key}={$val}";
                }
            } else {
                if (is_array($val)) {
                    foreach ($val as $subVal) {
                        $parts[] = (string)$subVal;
                    }
                } else {
                    $parts[] = (string)$val;
                }
            }
        }

        return implode(' ', $parts);
    }
}
