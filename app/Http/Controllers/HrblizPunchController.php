<?php

namespace App\Http\Controllers;

use App\Models\Biometrics;
use App\Models\DeviceLogs;
use App\Models\DeviceLogsHrbliz;
use App\Models\Devices;
use App\Services\ZkPunchForwarderService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class HrblizPunchController extends Controller
{
    /**
     * Render the UMIS-to-HRBLIZ selective log punch page.
     */
    public function index(ZkPunchForwarderService $zkForwarder)
    {
        $devices = Schema::hasTable('devices')
            ? Devices::orderByDesc('is_hrbliz')
                ->orderByDesc('is_active')
                ->orderBy('device_name', 'asc')
                ->get(['id', 'device_name', 'serial_number', 'ip_address', 'is_active', 'is_hrbliz'])
            : collect();

        return view('punches.hrbliz', [
            'zkHost' => $zkForwarder->getHost(),
            'zkForwardEnabled' => $zkForwarder->isEnabled(),
            'defaultDeviceSn' => (string)config('zkteco.device_sn', 'RKQ4242300018'),
            'batchSize' => $zkForwarder->getBatchSize(),
            'devices' => $devices,
            'hasHrblizLogsTable' => Schema::hasTable('device_logs_hrbliz'),
        ]);
    }

    /**
     * Check live connectivity to the HRBLIZ / ZKTeco Integration Server (:8080).
     */
    public function health(ZkPunchForwarderService $zkForwarder): JsonResponse
    {
        $health = $zkForwarder->checkHealth();

        return response()->json([
            'success' => $health['success'],
            'host' => $zkForwarder->getHost(),
            'forward_enabled' => $zkForwarder->isEnabled(),
            'latency_ms' => $health['latency_ms'],
            'data' => $health['data'],
            'error' => $health['error'],
        ]);
    }

    /**
     * Search employees by name, UMIS biometric_id, or HRBLIZ biometric_id.
     */
    public function searchEmployees(Request $request): JsonResponse
    {
        $q = trim((string)$request->query('q', ''));
        $limit = min(max((int)$request->query('limit', 25), 1), 100);

        if (!Schema::hasTable('biometrics')) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $hasEmployeeProfiles = Schema::hasTable('employee_profiles') && Schema::hasTable('personal_informations');

        $query = Biometrics::query()->select('id', 'biometric_id', 'hrbliz_biometric_id', 'name');

        if ($hasEmployeeProfiles) {
            $query->with('employeeProfile.personalInformation');
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q, $hasEmployeeProfiles) {
                $sub->where('biometric_id', 'LIKE', "{$q}%")
                    ->orWhere('hrbliz_biometric_id', 'LIKE', "{$q}%")
                    ->orWhere('name', 'LIKE', "%{$q}%");

                if ($hasEmployeeProfiles) {
                    $sub->orWhereHas('employeeProfile.personalInformation', function ($pi) use ($q) {
                        $pi->where('first_name', 'LIKE', "%{$q}%")
                            ->orWhere('last_name', 'LIKE', "%{$q}%")
                            ->orWhere('middle_name', 'LIKE', "%{$q}%");
                    });
                }
            });
        }

        $results = $query->orderBy('name', 'asc')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $results->map(function (Biometrics $bio) {
                $formattedName = $this->resolveFormattedEmployeeName($bio);
                $hrblizId = !empty($bio->hrbliz_biometric_id) ? (string)$bio->hrbliz_biometric_id : null;

                return [
                    'biometric_id' => (string)$bio->biometric_id,
                    'hrbliz_biometric_id' => $hrblizId,
                    'is_mapped' => $hrblizId !== null,
                    'name' => $formattedName ?: ('Employee #' . $bio->biometric_id),
                ];
            })->values(),
        ]);
    }

    /**
     * Load UMIS logs for the selected users & date range, enriched with
     * HRBLIZ PIN mappings, UMIS schedule classification (0/1), and original device SN.
     */
    public function fetchLogs(Request $request, ZkPunchForwarderService $zkForwarder): JsonResponse
    {
        $validated = $request->validate([
            'biometric_ids' => ['required', 'array', 'min:1'],
            'biometric_ids.*' => ['required', 'string', 'max:64'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'device_name' => ['nullable', 'string', 'max:200'],
            'include_hrbliz_logs' => ['nullable'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);

        $biometricIds = array_values(array_unique(array_filter(
            array_map(fn($v) => trim((string)$v), $validated['biometric_ids']),
            fn($v) => $v !== ''
        )));

        if (empty($biometricIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one user to load logs.',
            ], 422);
        }

        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $deviceFilter = trim((string)($validated['device_name'] ?? ''));
        $includeHrblizLogs = filter_var(
            $request->input('include_hrbliz_logs', $request->query('include_hrbliz_logs', false)),
            FILTER_VALIDATE_BOOLEAN
        );
        $limit = min(max((int)($validated['limit'] ?? 2000), 1), 5000);

        // Preload biometrics mapping & names for selected users
        $bioMap = $this->loadBiometricMap($biometricIds);

        // Gather raw UMIS logs
        $rawRecords = [];
        $truncated = false;

        if (Schema::hasTable('device_logs')) {
            $q = DeviceLogs::query()
                ->whereIn('biometric_id', $biometricIds)
                ->whereBetween('dtr_date', [$startDate, $endDate]);

            if ($deviceFilter !== '') {
                $q->where('device_name', $deviceFilter);
            }

            $stdLogs = $q->orderBy('date_time', 'asc')
                ->limit($limit + 1)
                ->get(['id', 'biometric_id', 'name', 'dtr_date', 'date_time', 'status', 'device_name']);

            if ($stdLogs->count() > $limit) {
                $truncated = true;
                $stdLogs = $stdLogs->take($limit);
            }

            foreach ($stdLogs as $log) {
                $rawRecords[] = [
                    'log_id' => (int)$log->id,
                    'source' => 'device_logs',
                    'canonical_pin' => (string)$log->biometric_id,
                    'log_name' => $log->name,
                    'dtr_date' => (string)$log->dtr_date,
                    'time' => Carbon::parse($log->date_time)->format('Y-m-d H:i:s'),
                    'status' => (int)($log->status ?? 0),
                    'device_name' => $log->device_name,
                ];
            }
        }

        if ($includeHrblizLogs && Schema::hasTable('device_logs_hrbliz')) {
            $remaining = $limit - count($rawRecords);
            if ($remaining > 0) {
                $q2 = DeviceLogsHrbliz::query()
                    ->whereIn('biometric_id', $biometricIds)
                    ->whereBetween('dtr_date', [$startDate, $endDate]);

                if ($deviceFilter !== '') {
                    $q2->where('device_name', $deviceFilter);
                }

                $hrbLogs = $q2->orderBy('date_time', 'asc')
                    ->limit($remaining + 1)
                    ->get(['id', 'biometric_id', 'name', 'dtr_date', 'date_time', 'status', 'device_name']);

                if ($hrbLogs->count() > $remaining) {
                    $truncated = true;
                    $hrbLogs = $hrbLogs->take($remaining);
                }

                foreach ($hrbLogs as $log) {
                    $rawRecords[] = [
                        'log_id' => (int)$log->id,
                        'source' => 'device_logs_hrbliz',
                        'canonical_pin' => (string)$log->biometric_id,
                        'log_name' => $log->name,
                        'dtr_date' => (string)$log->dtr_date,
                        'time' => Carbon::parse($log->date_time)->format('Y-m-d H:i:s'),
                        'status' => (int)($log->status ?? 0),
                        'device_name' => $log->device_name,
                    ];
                }
            }
        }

        if (empty($rawRecords)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'meta' => [
                    'total' => 0,
                    'mapped_count' => 0,
                    'unmapped_count' => 0,
                    'check_in_count' => 0,
                    'check_out_count' => 0,
                    'truncated' => false,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ],
            ]);
        }

        // Sort chronologically before classifying so same-day punches are ordered consistently
        usort($rawRecords, function ($a, $b) {
            $cmp = strcmp($a['time'], $b['time']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return ($a['log_id'] <=> $b['log_id']);
        });

        // Pre-classify all logs in a single pass via ZkPunchForwarderService (bypassing ZK_FORWARD_DEVICE_IDS)
        $prepared = $zkForwarder->prepareBatch(
            $rawRecords,
            device: null,
            bypassDeviceFilter: true,
            forceScheduleClassification: true
        );

        $previewByKey = [];
        foreach ($prepared['preview'] as $idx => $prev) {
            $key = "{$prev['canonical_pin']}|{$prev['time']}|{$prev['source']}";
            $previewByKey[$key][] = $prev;
        }

        $deviceSnMap = $this->loadDeviceSnMap(array_column($rawRecords, 'device_name'));
        $defaultDeviceSn = (string)config('zkteco.device_sn', 'RKQ4242300018');

        $rows = [];
        $mappedCount = 0;
        $unmappedCount = 0;
        $checkInCount = 0;
        $checkOutCount = 0;

        foreach ($rawRecords as $rec) {
            $pin = $rec['canonical_pin'];
            $key = "{$pin}|{$rec['time']}|{$rec['source']}";
            $prev = !empty($previewByKey[$key]) ? array_shift($previewByKey[$key]) : null;

            $bioInfo = $bioMap[$pin] ?? null;
            $hrblizId = $bioInfo['hrbliz_biometric_id'] ?? null;
            $isMapped = $hrblizId !== null;

            $displayName = $bioInfo['name']
                ?? $this->cleanEmployeeName((string)($rec['log_name'] ?? ''))
                ?: ('Employee #' . $pin);

            $resolvedStatus = isset($prev['status']) ? (int)$prev['status'] : 0;
            if ($resolvedStatus !== 0 && $resolvedStatus !== 1) {
                $hour = (int)date('H', strtotime($rec['time']));
                $resolvedStatus = $hour < 12 ? 0 : 1;
            }

            $deviceName = trim((string)($rec['device_name'] ?? ''));
            $resolvedDeviceSn = ($deviceName !== '' && isset($deviceSnMap[$deviceName]))
                ? $deviceSnMap[$deviceName]
                : $defaultDeviceSn;

            if ($isMapped) {
                $mappedCount++;
            } else {
                $unmappedCount++;
            }

            if ($resolvedStatus === 0) {
                $checkInCount++;
            } else {
                $checkOutCount++;
            }

            $rows[] = [
                'row_key' => "{$rec['source']}:{$rec['log_id']}",
                'log_id' => $rec['log_id'],
                'source' => $rec['source'],
                'biometric_id' => $pin,
                'hrbliz_biometric_id' => $hrblizId,
                'is_mapped' => $isMapped,
                'name' => $displayName,
                'dtr_date' => $rec['dtr_date'],
                'date_time' => $rec['time'],
                'raw_status' => $rec['status'],
                'resolved_status' => $resolvedStatus,
                'classification_source' => $prev['classification_source'] ?? 'default',
                'classification_slot' => $prev['classification_slot'] ?? null,
                'device_name' => $deviceName !== '' ? $deviceName : 'Unknown Device',
                'resolved_device_sn' => $resolvedDeviceSn,
            ];
        }

        return response()->json([
            'success' => true,
            'data' => $rows,
            'meta' => [
                'total' => count($rows),
                'mapped_count' => $mappedCount,
                'unmapped_count' => $unmappedCount,
                'check_in_count' => $checkInCount,
                'check_out_count' => $checkOutCount,
                'truncated' => $truncated,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    /**
     * Push selected UMIS logs directly to the HRBLIZ / ZKTeco server (:8080 /api/punches).
     * Does NOT write to local UMIS device_logs or device_logs_hrbliz tables.
     */
    public function pushLogs(Request $request, ZkPunchForwarderService $zkForwarder): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:5000'],
            'items.*.row_key' => ['nullable', 'string', 'max:120'],
            'items.*.biometric_id' => ['required', 'string', 'max:64'],
            'items.*.date_time' => ['required', 'string', 'max:32'],
            'items.*.status' => ['required', 'integer', Rule::in([0, 1])],
            'items.*.device_name' => ['nullable', 'string', 'max:200'],
            'items.*.device_sn' => ['nullable', 'string', 'max:200'],
            'allow_unmapped_fallback' => ['nullable', 'boolean'],
            'device_sn_override' => ['nullable', 'string', 'max:200'],
        ]);

        if (!$zkForwarder->isEnabled()) {
            return response()->json([
                'success' => false,
                'message' => 'HRBLIZ / ZKTeco forwarding is disabled in configuration (ZK_SERVER_FORWARD_ENABLED=false).',
                'target_host' => $zkForwarder->getHost(),
            ], 503);
        }

        $items = $validated['items'];
        $allowUnmappedFallback = (bool)($validated['allow_unmapped_fallback'] ?? false);
        $deviceSnOverride = trim((string)($validated['device_sn_override'] ?? ''));
        $defaultDeviceSn = (string)config('zkteco.device_sn', 'RKQ4242300018');

        // Preload authoritative biometrics mappings & device SNs from DB
        $canonicalPins = array_values(array_unique(array_map(fn($i) => trim((string)$i['biometric_id']), $items)));
        $bioMap = $this->loadBiometricMap($canonicalPins);

        $deviceNames = array_values(array_unique(array_filter(
            array_map(fn($i) => trim((string)($i['device_name'] ?? '')), $items),
            fn($v) => $v !== ''
        )));
        $deviceSnMap = $this->loadDeviceSnMap($deviceNames);

        $payloads = [];
        $pushedKeys = [];
        $skippedUnmapped = [];
        $invalidItems = [];

        foreach ($items as $idx => $item) {
            $canonicalPin = trim((string)$item['biometric_id']);
            $rowKey = $item['row_key'] ?? ("item:{$idx}");

            try {
                $formattedDateTime = Carbon::parse($item['date_time'])->format('Y-m-d H:i:s');
            } catch (\Throwable $e) {
                $invalidItems[] = [
                    'row_key' => $rowKey,
                    'biometric_id' => $canonicalPin,
                    'reason' => 'Invalid timestamp: ' . $item['date_time'],
                ];
                continue;
            }

            $bioInfo = $bioMap[$canonicalPin] ?? null;
            $hrblizPin = $bioInfo['hrbliz_biometric_id'] ?? null;

            if ($hrblizPin === null) {
                if (!$allowUnmappedFallback) {
                    $skippedUnmapped[] = [
                        'row_key' => $rowKey,
                        'biometric_id' => $canonicalPin,
                        'date_time' => $formattedDateTime,
                        'reason' => 'No hrbliz_biometric_id mapping found',
                    ];
                    continue;
                }
                $targetPin = $canonicalPin;
            } else {
                $targetPin = $hrblizPin;
            }

            // Resolve device_sn: explicit override > original device SN from DB > item SN > default ZK_SERVER_DEVICE_SN
            $itemDeviceName = trim((string)($item['device_name'] ?? ''));
            $itemDeviceSn = trim((string)($item['device_sn'] ?? ''));

            if ($deviceSnOverride !== '') {
                $resolvedSn = $deviceSnOverride;
            } elseif ($itemDeviceName !== '' && isset($deviceSnMap[$itemDeviceName])) {
                $resolvedSn = $deviceSnMap[$itemDeviceName];
            } elseif ($itemDeviceSn !== '') {
                $resolvedSn = $itemDeviceSn;
            } else {
                $resolvedSn = $defaultDeviceSn;
            }

            $status = (int)$item['status'];

            $payloads[] = [
                'pin' => $targetPin,
                'time' => $formattedDateTime,
                'status' => $status,
                'device_sn' => $resolvedSn,
                'created_at' => $formattedDateTime,
                'updated_at' => $formattedDateTime,
            ];

            $pushedKeys[] = $rowKey;
        }

        if (empty($payloads)) {
            $reason = !empty($skippedUnmapped)
                ? 'All selected logs belong to users without an HRBLIZ PIN mapping. Enable the fallback option or map them in HRBLIZ Biometrics Merge.'
                : 'No valid punch logs remained to send.';

            return response()->json([
                'success' => false,
                'message' => $reason,
                'target_host' => $zkForwarder->getHost(),
                'total_selected' => count($items),
                'total_sent' => 0,
                'inserted' => 0,
                'skipped_duplicates' => 0,
                'skipped_unmapped_count' => count($skippedUnmapped),
                'skipped_unmapped' => $skippedUnmapped,
                'invalid_count' => count($invalidItems),
                'pushed_keys' => [],
                'errors' => [$reason],
            ], 422);
        }

        // Send prepared payloads directly to :8080 /api/punches in configured batch chunks
        $result = $zkForwarder->sendPreparedBatch($payloads);

        Log::channel('device_logs')->info('Selective UMIS-to-HRBLIZ punch batch executed', [
            'target_host' => $zkForwarder->getHost(),
            'total_selected' => count($items),
            'total_sent' => $result['total'],
            'inserted' => $result['inserted'],
            'skipped_duplicates' => $result['skipped'],
            'skipped_unmapped' => count($skippedUnmapped),
            'allow_unmapped_fallback' => $allowUnmappedFallback,
            'device_sn_override' => $deviceSnOverride !== '' ? $deviceSnOverride : null,
            'success' => $result['success'],
            'errors' => $result['errors'],
        ]);

        $statusCode = $result['success'] ? 200 : 502;
        $message = $result['success']
            ? sprintf(
                'Pushed %d log(s) to HRBLIZ server: %d newly inserted, %d duplicate(s) skipped%s.',
                $result['total'],
                $result['inserted'],
                $result['skipped'],
                count($skippedUnmapped) > 0 ? sprintf(', %d unmapped skipped', count($skippedUnmapped)) : ''
            )
            : 'Push to HRBLIZ server finished with errors: ' . implode(' | ', $result['errors']);

        return response()->json([
            'success' => $result['success'],
            'message' => $message,
            'target_host' => $zkForwarder->getHost(),
            'total_selected' => count($items),
            'total_sent' => $result['total'],
            'inserted' => $result['inserted'],
            'skipped_duplicates' => $result['skipped'],
            'skipped_unmapped_count' => count($skippedUnmapped),
            'skipped_unmapped' => $skippedUnmapped,
            'invalid_count' => count($invalidItems),
            'pushed_keys' => $result['success'] ? $pushedKeys : [],
            'errors' => $result['errors'],
        ], $statusCode);
    }

    /**
     * Load canonical biometric_id -> [hrbliz_biometric_id, name] map in bulk.
     *
     * @param array<int, string> $canonicalPins
     * @return array<string, array{hrbliz_biometric_id: ?string, name: ?string}>
     */
    protected function loadBiometricMap(array $canonicalPins): array
    {
        if (empty($canonicalPins) || !Schema::hasTable('biometrics')) {
            return [];
        }

        $intPins = array_values(array_unique(array_map('intval', $canonicalPins)));
        $hasEmployeeProfiles = Schema::hasTable('employee_profiles') && Schema::hasTable('personal_informations');

        $query = Biometrics::query()
            ->whereIn('biometric_id', $intPins)
            ->select('id', 'biometric_id', 'hrbliz_biometric_id', 'name');

        if ($hasEmployeeProfiles) {
            $query->with('employeeProfile.personalInformation');
        }

        $map = [];
        foreach ($query->get() as $bio) {
            $key = (string)$bio->biometric_id;
            $hrb = !empty($bio->hrbliz_biometric_id) ? (string)$bio->hrbliz_biometric_id : null;
            $map[$key] = [
                'hrbliz_biometric_id' => $hrb,
                'name' => $this->resolveFormattedEmployeeName($bio),
            ];
        }

        return $map;
    }

    /**
     * Preload device_name / serial_number -> serial_number lookup map from devices table.
     *
     * @param array<int, ?string> $deviceNames
     * @return array<string, string>
     */
    protected function loadDeviceSnMap(array $deviceNames): array
    {
        if (!Schema::hasTable('devices')) {
            return [];
        }

        $names = array_values(array_unique(array_filter(
            array_map(fn($d) => trim((string)$d), $deviceNames),
            fn($d) => $d !== ''
        )));

        if (empty($names)) {
            return [];
        }

        $devices = Devices::query()
            ->whereIn('device_name', $names)
            ->orWhereIn('serial_number', $names)
            ->get(['device_name', 'serial_number']);

        $map = [];
        foreach ($devices as $dev) {
            if (!empty($dev->serial_number)) {
                $sn = trim((string)$dev->serial_number);
                if (!empty($dev->device_name)) {
                    $map[trim((string)$dev->device_name)] = $sn;
                }
                $map[$sn] = $sn;
            }
        }

        return $map;
    }

    /**
     * Format employee name consistently ("Firstname Middle Lastname").
     */
    protected function resolveFormattedEmployeeName(Biometrics $bio): ?string
    {
        if ($bio->relationLoaded('employeeProfile') && $bio->employeeProfile) {
            $pi = $bio->employeeProfile->personalInformation;
            if ($pi) {
                $empName = method_exists($pi, 'employeeName') ? $pi->employeeName() : $bio->employeeProfile->name();
                $cleaned = $this->cleanEmployeeName((string)$empName);
                if ($cleaned !== '' && $cleaned !== 'Unknown') {
                    return $cleaned;
                }
            }
        }

        if (!empty($bio->name)) {
            $cleaned = $this->cleanEmployeeName((string)$bio->name);
            if ($cleaned !== '' && $cleaned !== 'Unknown') {
                return $cleaned;
            }
        }

        return null;
    }

    protected function cleanEmployeeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        if (str_contains($name, ',')) {
            $parts = explode(',', $name, 2);
            $last = trim($parts[0]);
            $firstMiddle = trim($parts[1] ?? '');
            if ($firstMiddle !== '') {
                $name = $firstMiddle . ' ' . $last;
            }
        }

        return trim((string)preg_replace('/\s+/', ' ', $name));
    }
}
