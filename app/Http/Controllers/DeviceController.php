<?php

namespace App\Http\Controllers;

use App\Contracts\LogsRepositoryInterface;
use App\Models\Biometrics;
use App\Models\Devices;
use App\Services\BiometricSyncService;
use App\Services\DeviceCommandService;
use App\Services\DeviceService;
use App\Services\LogsService;
use App\Services\RegistrationLogger;
use App\Services\ZkPushParser;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DeviceController extends Controller
{
    
    public function __construct( 
        protected DeviceService $deviceService,
        protected LogsService $logsService,
        protected BiometricSyncService $syncService,
        protected ?DeviceCommandService $commandService = null
    ){
        $this->commandService = $commandService ?? app(DeviceCommandService::class);
    }

    protected static ?bool $hasLastSeenColumnCache = null;

    protected function hasLastSeenColumn(): bool
    {
        if (self::$hasLastSeenColumnCache === null) {
            self::$hasLastSeenColumnCache = Schema::hasColumn('devices', 'last_seen_at');
        }
        return self::$hasLastSeenColumnCache;
    }

    /**
     * Compute all device KPI stats in a single aggregate SQL query
     */
    protected function getDeviceStats(): array
    {
        $hasLastSeen = $this->hasLastSeenColumn();
        $onlineThreshold = now()->subMinutes(2)->toDateTimeString();

        $onlineExpr = $hasLastSeen
            ? "SUM(CASE WHEN last_seen_at IS NOT NULL AND last_seen_at >= ? THEN 1 ELSE 0 END)"
            : "0";

        $bindings = $hasLastSeen ? [$onlineThreshold] : [];

        $row = Devices::query()
            ->selectRaw(
                "COUNT(*) as total, " .
                "{$onlineExpr} as online, " .
                "SUM(CASE WHEN is_registration = 1 THEN 1 ELSE 0 END) as registering, " .
                "SUM(CASE WHEN for_attendance = 1 THEN 1 ELSE 0 END) as attendance, " .
                "SUM(CASE WHEN is_hrbliz = 1 THEN 1 ELSE 0 END) as hrbliz, " .
                "SUM(CASE WHEN receiver_by_default = 1 OR (receiver_by_default IS NULL AND (is_hrbliz IS NULL OR is_hrbliz = 0)) THEN 1 ELSE 0 END) as receive_sync",
                $bindings
            )
            ->first();

        $total = (int) ($row->total ?? 0);
        $online = (int) ($row->online ?? 0);
        $offline = max(0, $total - $online);
        $registering = (int) ($row->registering ?? 0);
        $operating = max(0, $total - $registering);
        $attendance = (int) ($row->attendance ?? 0);
        $hrbliz = (int) ($row->hrbliz ?? 0);
        $receiveSync = (int) ($row->receive_sync ?? 0);
        $availabilityRate = $total > 0 ? round(($online / $total) * 100, 1) : 0;

        return [
            'total' => $total,
            'online' => $online,
            'offline' => $offline,
            'registering' => $registering,
            'operating' => $operating,
            'attendance' => $attendance,
            'hrbliz' => $hrbliz,
            'receive_sync' => $receiveSync,
            'availability_rate' => $availabilityRate,
        ];
    }

    /**
     * Render the Biometric Device Management web view
     */
    public function managementView()
    {
        $stats = $this->getDeviceStats();

        return view('devices.index', [
            'totalDevices' => $stats['total'],
            'onlineDevices' => $stats['online'],
            'offlineDevices' => $stats['offline'],
            'registeringDevices' => $stats['registering'],
            'operatingDevices' => $stats['operating'],
            'attendanceDevices' => $stats['attendance'],
            'hrblizDevices' => $stats['hrbliz'],
            'receiveSyncDevices' => $stats['receive_sync'],
            'availabilityRate' => $stats['availability_rate'],
        ]);
    }

    /**
     * Get paginated and filtered list of devices with rich KPI stats
     */
    public function getPaginatedDevices(Request $request): JsonResponse
    {
        try {
            $query = Devices::query();

            // Search filter
            if ($search = trim((string)$request->input('search', ''))) {
                $query->where(function ($q) use ($search) {
                    $q->where('device_name', 'like', "%{$search}%")
                      ->orWhere('ip_address', 'like', "%{$search}%")
                      ->orWhere('serial_number', 'like', "%{$search}%")
                      ->orWhere('mac_address', 'like', "%{$search}%");
                });
            }

            $hasLastSeen = $this->hasLastSeenColumn();

            // Status filter
            $status = $request->input('status', 'all');
            if ($status === 'online') {
                if ($hasLastSeen) {
                    $query->whereNotNull('last_seen_at')
                          ->where('last_seen_at', '>=', now()->subMinutes(2));
                } else {
                    $query->whereRaw('1 = 0');
                }
            } elseif ($status === 'offline') {
                if ($hasLastSeen) {
                    $query->where(function ($q) {
                        $q->whereNull('last_seen_at')
                          ->orWhere('last_seen_at', '<', now()->subMinutes(2));
                    });
                }
            }

            // Device type / role filter
            $type = $request->input('type', 'all');
            if ($type === 'operating') {
                $query->where('is_registration', 0);
            } elseif ($type === 'registering') {
                $query->where('is_registration', 1);
            } elseif ($type === 'attendance') {
                $query->where('for_attendance', 1);
            } elseif ($type === 'non_attendance') {
                $query->where('for_attendance', 0);
            }

            // Active filter
            $active = $request->input('active', 'all');
            if ($active === '1' || $active === 'true') {
                $query->where('is_active', 1);
            } elseif ($active === '0' || $active === 'false') {
                $query->where('is_active', 0);
            }

            // Attendance filter
            $attendance = $request->input('attendance', 'all');
            if ($attendance === '1' || $attendance === 'true') {
                $query->where('for_attendance', 1);
            } elseif ($attendance === '0' || $attendance === 'false') {
                $query->where('for_attendance', 0);
            }

            // HRBLIZ filter
            $hrbliz = $request->input('hrbliz', $request->input('is_hrbliz', 'all'));
            if ($hrbliz === '1' || $hrbliz === 'true' || $hrbliz === 'hrbliz') {
                $query->where('is_hrbliz', 1);
            } elseif ($hrbliz === '0' || $hrbliz === 'false' || $hrbliz === 'standard') {
                $query->where(function ($q) {
                    $q->whereNull('is_hrbliz')->orWhere('is_hrbliz', 0);
                });
            }

            // Receive Sync filter
            $receiver = $request->input('receiver', $request->input('receive_sync', $request->input('receiver_by_default', 'all')));
            if ($receiver === '1' || $receiver === 'true' || $receiver === 'yes') {
                $query->canReceiveSync();
            } elseif ($receiver === '0' || $receiver === 'false' || $receiver === 'no') {
                $query->where(function ($q) {
                    $q->where('receiver_by_default', 0)
                      ->orWhere(function ($hrb) {
                          $hrb->where('is_hrbliz', 1)
                              ->whereNull('receiver_by_default');
                      });
                });
            }

            // Dynamic Sorting
            $sortBy = $request->input('sort_by', 'id');
            $sortDir = strtolower($request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
            $allowedSort = ['id', 'device_name', 'ip_address', 'is_active', 'is_registration', 'for_attendance', 'is_hrbliz'];
            if ($hasLastSeen) {
                $allowedSort[] = 'last_seen_at';
            }
            if (in_array($sortBy, $allowedSort)) {
                $query->orderBy($sortBy, $sortDir);
            } else {
                $query->orderBy('id', 'asc');
            }

            // KPI Stats calculated across entire device inventory in a single query
            $stats = $this->getDeviceStats();

            $perPage = $request->input('per_page', 10);
            if ($perPage === 'all' || (int)$perPage <= 0 || (int)$perPage > 200) {
                $items = $query->get();
                $totalCount = $items->count();
                $mapped = $items->map(fn($d) => $this->formatDeviceItem($d));
                $result = [
                    'data' => $mapped,
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => $totalCount,
                        'total' => $totalCount,
                        'last_page' => 1,
                        'from' => $totalCount > 0 ? 1 : 0,
                        'to' => $totalCount,
                    ],
                ];
            } else {
                $paginator = $query->paginate((int)$perPage);
                $mapped = collect($paginator->items())->map(fn($d) => $this->formatDeviceItem($d));
                $result = [
                    'data' => $mapped,
                    'meta' => [
                        'current_page' => $paginator->currentPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'last_page' => $paginator->lastPage(),
                        'from' => $paginator->firstItem(),
                        'to' => $paginator->lastItem(),
                    ],
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $result['data'],
                'meta' => $result['meta'],
                'stats' => $stats,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Format a device model into a rich representation
     */
    protected function formatDeviceItem(Devices $device): array
    {
        $isOnline = $device->isOnline();
        return [
            'id' => $device->id,
            'device_id' => $device->device_id,
            'device_name' => $device->device_name,
            'serial_number' => $device->serial_number,
            'mac_address' => $device->mac_address,
            'ip_address' => $device->ip_address,
            'soap_port' => $device->soap_port ?? '80',
            'udp_port' => $device->udp_port ?? '4370',
            'com_key' => $device->com_key ?? '0',
            'is_active' => (bool)$device->is_active,
            'is_registration' => (bool)$device->is_registration,
            'for_attendance' => (bool)$device->for_attendance,
            'is_hrbliz' => (bool)$device->is_hrbliz,
            'receiver_by_default' => method_exists($device, 'canReceiveSync') ? $device->canReceiveSync() : (bool)($device->receiver_by_default ?? false),
            'is_online' => $isOnline,
            'connection_status' => $isOnline ? 'online' : 'offline',
            'last_seen_at' => $device->last_seen_at ? $device->last_seen_at->toDateTimeString() : null,
            'last_seen_human' => $device->last_seen_at ? $device->last_seen_at->diffForHumans() : 'Never',
            'last_cleared_at' => $device->last_cleared_at ? $device->last_cleared_at->toDateTimeString() : null,
            'created_at' => $device->created_at ? $device->created_at->toDateTimeString() : null,
        ];
    }

    /**
     * Get all devices
     */
    public function index(): JsonResponse
    {
        try {
            $devices = $this->deviceService->getOnlineDevices();
            return response()->json([
                'success' => true,
                'data' => $devices
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all devices with connection status
     */
    public function getAllWithStatus(): JsonResponse
    {
        try {
            $devices = $this->deviceService->getAllDevicesWithStatus();
            return response()->json([
                'success' => true,
                'data' => $devices
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Test connection to a single device (TCP socket + TAD/Push diagnostics)
     */
    public function testConnection(int $id): JsonResponse
    {
        try {
            $result = $this->deviceService->testDeviceConnection($id);
            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Alias for testConnection matching legacy status route
     */
    public function status(int $id): JsonResponse
    {
        return $this->testConnection($id);
    }

    /**
     * Test connection across all devices in inventory
     */
    public function testAllConnections(): JsonResponse
    {
        try {
            @set_time_limit(180);
            $devices = Devices::all();
            $results = [];
            $onlineCount = 0;
            $offlineCount = 0;

            foreach ($devices as $device) {
                $res = $this->deviceService->testDeviceConnection($device);
                $results[$device->id] = $res;
                if ($res['is_online']) {
                    $onlineCount++;
                } else {
                    $offlineCount++;
                }
            }

            return response()->json([
                'success' => true,
                'total' => count($devices),
                'online' => $onlineCount,
                'offline' => $offlineCount,
                'data' => $results,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update device friendly name and/or operational roles (is_registration, for_attendance, is_active).
     * All hardware and network parameters remain locked as read-only.
     */
    public function updateName(Request $request, int $id): JsonResponse
    {
        try {
            $device = Devices::find($id);
            if (!$device) {
                return response()->json([
                    'success' => false,
                    'message' => "Device [ID: {$id}] not found",
                ], 404);
            }

            $validated = $request->validate([
                'device_name' => 'nullable|string|min:1|max:100',
                'is_registration' => 'nullable|boolean',
                'for_attendance' => 'nullable|boolean',
                'is_active' => 'nullable|boolean',
                'is_hrbliz' => 'nullable|boolean',
                'receiver_by_default' => 'nullable|boolean',
            ]);

            $updates = [];
            $changesDesc = [];

            if ($request->filled('device_name')) {
                $newName = trim($validated['device_name']);
                if ($newName !== $device->device_name) {
                    $updates['device_name'] = $newName;
                    $changesDesc[] = "name to '{$newName}'";
                }
            }

            if ($request->has('is_registration')) {
                $isReg = (bool)$request->input('is_registration');
                if ($isReg !== (bool)$device->is_registration) {
                    $updates['is_registration'] = $isReg;
                    $changesDesc[] = $isReg ? 'set as Registering terminal' : 'set as Operating terminal';
                }
            }

            if ($request->has('for_attendance')) {
                $forAtt = (bool)$request->input('for_attendance');
                if ($forAtt !== (bool)$device->for_attendance) {
                    $updates['for_attendance'] = $forAtt;
                    $changesDesc[] = $forAtt ? 'enabled Attendance capture' : 'disabled Attendance capture';
                }
            }

            if ($request->has('is_active')) {
                $isActive = (bool)$request->input('is_active');
                if ($isActive !== (bool)$device->is_active) {
                    $updates['is_active'] = $isActive;
                    $changesDesc[] = $isActive ? 'activated terminal' : 'deactivated terminal';
                }
            }

            if ($request->has('is_hrbliz')) {
                $isHrbliz = (bool)$request->input('is_hrbliz');
                if ($isHrbliz !== (bool)$device->is_hrbliz) {
                    $updates['is_hrbliz'] = $isHrbliz;
                    if ($isHrbliz) {
                        $updates['receiver_by_default'] = false;
                        $updates['is_registration'] = false;
                        $updates['for_attendance'] = true;
                    }
                    $changesDesc[] = $isHrbliz ? 'marked as HRBLIZ terminal (send-only attendance)' : 'marked as Standard terminal';
                }
            }

            if ($request->has('receiver_by_default')) {
                $receiverByDefault = (bool)$request->input('receiver_by_default');
                if ($receiverByDefault !== (bool)($device->receiver_by_default ?? true)) {
                    $updates['receiver_by_default'] = $receiverByDefault;
                    $changesDesc[] = $receiverByDefault ? 'enabled sync receiving' : 'disabled sync receiving (send-only mode)';
                }
            }

            if (!empty($updates)) {
                $device->update($updates);
                $summary = implode(', ', $changesDesc);
                Log::channel('device_logs')->info("Device [ID: {$id}] updated: {$summary}");
                $message = "Device updated successfully: {$summary}";
            } else {
                $message = "No changes detected for device";
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $this->formatDeviceItem($device->fresh()),
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->validator->errors()->first() ?? 'Invalid parameters',
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update device operational role flags (is_registration, for_attendance, is_active).
     */
    public function updateRoles(Request $request, int $id): JsonResponse
    {
        return $this->updateName($request, $id);
    }

    /**
     * Manually create a new biometric device record.
     * Hardware identifiers (IP, SN) must be provided by the operator.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'device_name'        => 'required|string|min:1|max:100',
                'ip_address'         => 'required|string|max:45|unique:devices,ip_address',
                'serial_number'      => 'nullable|string|max:100|unique:devices,serial_number',
                'soap_port'          => 'nullable|integer|min:1|max:65535',
                'udp_port'           => 'nullable|integer|min:1|max:65535',
                'com_key'            => 'nullable|string|max:50',
                'fp_version'         => 'nullable|string|in:v9,v10',
                'is_active'          => 'nullable|boolean',
                'is_registration'    => 'nullable|boolean',
                'for_attendance'     => 'nullable|boolean',
                'is_hrbliz'          => 'nullable|boolean',
                'receiver_by_default'=> 'nullable|boolean',
            ]);

            $isHrbliz = (bool)($validated['is_hrbliz'] ?? false);
            $device = Devices::create([
                'device_name'        => trim($validated['device_name']),
                'ip_address'         => trim($validated['ip_address']),
                'serial_number'      => isset($validated['serial_number']) ? trim($validated['serial_number']) : null,
                'soap_port'          => $validated['soap_port'] ?? 80,
                'udp_port'           => $validated['udp_port'] ?? 4370,
                'com_key'            => $validated['com_key'] ?? '0',
                'fp_version'         => $validated['fp_version'] ?? null,
                'is_active'          => (bool)($validated['is_active'] ?? true),
                'is_registration'    => $isHrbliz ? false : (bool)($validated['is_registration'] ?? false),
                'for_attendance'     => $isHrbliz ? true : (bool)($validated['for_attendance'] ?? false),
                'is_hrbliz'          => $isHrbliz,
                'receiver_by_default'=> isset($validated['receiver_by_default']) ? (bool)$validated['receiver_by_default'] : ($isHrbliz ? false : true),
            ]);

            Log::channel('device_logs')->info("Device manually created: [{$device->id}] {$device->device_name} @ {$device->ip_address}");

            return response()->json([
                'success' => true,
                'message' => "Device '{$device->device_name}' created successfully",
                'data'    => $this->formatDeviceItem($device->fresh()),
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->validator->errors()->first() ?? 'Invalid parameters',
                'errors'  => $ve->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->error('DeviceController::store() error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create device: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Legacy UMIS compatibility endpoint for updating device status flags
     */
    public function updateDeviceStatusLegacy(Request $request): JsonResponse
    {
        try {
            $id = $request->input('id');
            $field = $request->input('field');
            $value = $request->input('value');

            $allowedFields = ['is_active', 'is_registration', 'for_attendance', 'receiver_by_default', 'is_hrbliz'];
            if (!in_array($field, $allowedFields)) {
                return response()->json(['message' => "Field '{$field}' cannot be updated"], 422);
            }

            $device = Devices::find($id);
            if (!$device) {
                return response()->json(['message' => "Device not found"], 404);
            }

            $updates = [$field => (bool)$value];
            if ($field === 'is_hrbliz' && (bool)$value === true) {
                $updates['receiver_by_default'] = false;
                $updates['is_registration'] = false;
                $updates['for_attendance'] = true;
            }

            $device->update($updates);
            return response()->json([
                'success' => true,
                'message' => 'Device status updated successfully',
                'data' => $this->formatDeviceItem($device->fresh())
            ]);
        } catch (\Throwable $th) {
            return response()->json(['message' => $th->getMessage()], 500);
        }
    }

    /**
     * Turn off device
     */
    public function powerOff(int $id): JsonResponse
    {
        try {
            $this->deviceService->turnOffDevice($id);

            return response()->json([
                'success' => true,
                'message' => 'Device turned off successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Sync device time
     */
    public function syncTime(int $id): JsonResponse
    {
        try {
            $result = $this->deviceService->syncDeviceTime($id);

            return response()->json([
                'success' => true,
                'message' => $result['message'] ?? 'Device time synced successfully',
                'data' => $result,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Sync time across all active devices
     */
    public function syncAllTime(): JsonResponse
    {
        try {
            @set_time_limit(180);
            $devices = Devices::active()->canReceiveSync()->get();
            $results = [];
            $successCount = 0;
            $failCount = 0;

            foreach ($devices as $device) {
                try {
                    $res = $this->deviceService->syncDeviceTime($device->id);
                    $results[] = $res;
                    $successCount++;
                } catch (\Throwable $e) {
                    $results[] = [
                        'device_id' => $device->id,
                        'device_name' => $device->device_name,
                        'success' => false,
                        'message' => $e->getMessage(),
                    ];
                    $failCount++;
                }
            }

            return response()->json([
                'success' => true,
                'total' => $devices->count(),
                'successful' => $successCount,
                'failed' => $failCount,
                'data' => $results,
                'message' => "Time synchronization dispatched to {$successCount} device(s)",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get device info
     */
    public function show(int $id): JsonResponse
    {
        try {
            $info = $this->deviceService->getDeviceInfo($id);

            return response()->json([
                'success' => true,
                'data' => $info
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Restart device
     */
    public function restart(int $id): JsonResponse
    {
        try {
            $result = $this->deviceService->restartDevice($id);

            return response()->json([
                'success' => true,
                'message' => $result['message'] ?? 'Device restarted successfully',
                'data' => $result,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Restart multiple devices in batch
     */
    public function restartBatch(Request $request): JsonResponse
    {
        try {
            $ids = $request->input('device_ids', []);
            if (empty($ids) || !is_array($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No devices specified for restart',
                ], 422);
            }

            $results = [];
            $successCount = 0;
            $failCount = 0;

            foreach ($ids as $id) {
                try {
                    $res = $this->deviceService->restartDevice((int)$id);
                    $results[] = $res;
                    $successCount++;
                } catch (\Throwable $e) {
                    $results[] = [
                        'device_id' => (int)$id,
                        'success' => false,
                        'message' => $e->getMessage(),
                    ];
                    $failCount++;
                }
            }

            return response()->json([
                'success' => true,
                'total' => count($ids),
                'successful' => $successCount,
                'failed' => $failCount,
                'data' => $results,
                'message' => "Restart command dispatched to {$successCount} device(s)",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Manually pull attendance logs from active devices or a specific device
     */
    public function pullLogs(Request $request): JsonResponse
    {
        try {
            @set_time_limit(300);

            $deviceId = $request->input('device_id') ?? $request->query('device_id');
            $options = array_filter([
                'date' => $request->input('date') ?? $request->query('date'),
                'start_date' => $request->input('start_date') ?? $request->query('start_date'),
                'end_date' => $request->input('end_date') ?? $request->query('end_date'),
                'pin' => $request->input('pin') ?? $request->query('pin') ?? $request->input('biometric_id') ?? $request->query('biometric_id'),
            ], fn($v) => $v !== null && $v !== '');

            if ($deviceId) {
                $result = $this->deviceService->pullLogsFromDevice((int)$deviceId, $options);
                return response()->json([
                    'success' => ($result['status'] ?? '') === 'success',
                    'data' => $result,
                ]);
            }

            $result = $this->deviceService->pullLogsFromActiveDevices($options);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Manually pull attendance logs from a specific device by ID
     */
    public function pullDeviceLogs(Request $request, int $id): JsonResponse
    {
        try {
            @set_time_limit(180);

            $options = array_filter([
                'date' => $request->input('date') ?? $request->query('date'),
                'start_date' => $request->input('start_date') ?? $request->query('start_date'),
                'end_date' => $request->input('end_date') ?? $request->query('end_date'),
                'pin' => $request->input('pin') ?? $request->query('pin') ?? $request->input('biometric_id') ?? $request->query('biometric_id'),
            ], fn($v) => $v !== null && $v !== '');

            $result = $this->deviceService->pullLogsFromDevice($id, $options);

            return response()->json([
                'success' => ($result['status'] ?? '') === 'success',
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Request device(s) to resend attendance logs via ADMS HTTP push command (DATA QUERY ATTLOG)
     */
    public function requestLogResend(Request $request): JsonResponse
    {
        try {
            $deviceId = $request->input('device_id') ?? $request->query('device_id');
            $options = array_filter([
                'date' => $request->input('date') ?? $request->query('date'),
                'start_date' => $request->input('start_date') ?? $request->query('start_date'),
                'end_date' => $request->input('end_date') ?? $request->query('end_date'),
                'type' => $request->input('type') ?? $request->query('type'),
            ], fn($v) => $v !== null && $v !== '');

            if ($deviceId) {
                $result = $this->deviceService->requestLogResend((int)$deviceId, $options);
                return response()->json([
                    'success' => ($result['status'] ?? '') === 'queued',
                    'data' => $result,
                ]);
            }

            $result = $this->deviceService->requestLogResendFromActiveDevices($options);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Request a specific device to resend attendance logs by ID
     */
    public function requestDeviceLogResend(Request $request, int $id): JsonResponse
    {
        try {
            $options = array_filter([
                'date' => $request->input('date') ?? $request->query('date'),
                'start_date' => $request->input('start_date') ?? $request->query('start_date'),
                'end_date' => $request->input('end_date') ?? $request->query('end_date'),
                'type' => $request->input('type') ?? $request->query('type'),
            ], fn($v) => $v !== null && $v !== '');

            $result = $this->deviceService->requestLogResend($id, $options);

            return response()->json([
                'success' => ($result['status'] ?? '') === 'queued',
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Safely clear attendance logs from active biometric devices or a specific device
     */
    public function clearAttendanceLogs(Request $request): JsonResponse
    {
        try {
            @set_time_limit(300);

            $deviceId = $request->input('device_id') ?? $request->query('device_id');
            $options = [
                'method' => strtolower($request->input('method') ?? $request->query('method', 'both')),
                'force' => filter_var($request->input('force') ?? $request->query('force', false), FILTER_VALIDATE_BOOLEAN),
                'dry_run' => filter_var($request->input('dry_run') ?? $request->query('dry_run', false), FILTER_VALIDATE_BOOLEAN),
                'skip_sync' => filter_var($request->input('skip_sync') ?? $request->query('skip_sync', false), FILTER_VALIDATE_BOOLEAN),
                'catch_up' => filter_var($request->input('catch_up') ?? $request->query('catch_up', false), FILTER_VALIDATE_BOOLEAN),
                'older_than' => (int)($request->input('older_than') ?? $request->query('older_than', 7)),
            ];

            if ($deviceId) {
                $result = $this->deviceService->clearAttendanceLogsFromDevice((int)$deviceId, $options);
                $isOk = in_array($result['status'] ?? '', ['success', 'queued', 'dry_run_success', 'skipped_offline']);
                return response()->json([
                    'success' => $isOk,
                    'data' => $result,
                ]);
            }

            $result = $this->deviceService->clearAttendanceLogsFromActiveDevices($options);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Safely clear attendance logs from a specific biometric device by ID
     */
    public function clearDeviceAttendanceLogs(Request $request, int $id): JsonResponse
    {
        try {
            @set_time_limit(180);

            $options = [
                'method' => strtolower($request->input('method') ?? $request->query('method', 'both')),
                'force' => filter_var($request->input('force') ?? $request->query('force', false), FILTER_VALIDATE_BOOLEAN),
                'dry_run' => filter_var($request->input('dry_run') ?? $request->query('dry_run', false), FILTER_VALIDATE_BOOLEAN),
                'skip_sync' => filter_var($request->input('skip_sync') ?? $request->query('skip_sync', false), FILTER_VALIDATE_BOOLEAN),
            ];

            $result = $this->deviceService->clearAttendanceLogsFromDevice($id, $options);
            $isOk = in_array($result['status'] ?? '', ['success', 'queued', 'dry_run_success', 'skipped_offline']);

            return response()->json([
                'success' => $isOk,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Prune historical device logs from MySQL database older than retention period (default 1 year)
     */
    public function pruneDatabaseLogs(Request $request): JsonResponse
    {
        try {
            @set_time_limit(600);

            $years = (int)($request->input('years') ?? $request->query('years', 1));
            $days = $request->input('days') ?? $request->query('days');
            $before = $request->input('before') ?? $request->query('before');
            $chunkSize = (int)($request->input('chunk') ?? $request->query('chunk', 2000));
            $archive = filter_var($request->input('archive') ?? $request->query('archive', false), FILTER_VALIDATE_BOOLEAN);
            $dryRun = filter_var($request->input('dry_run') ?? $request->query('dry_run', false), FILTER_VALIDATE_BOOLEAN);

            if (!empty($before)) {
                $cutoffDate = \Carbon\Carbon::parse($before)->format('Y-m-d');
            } elseif ($days !== null) {
                $cutoffDate = now()->subDays((int)$days)->format('Y-m-d');
            } else {
                $cutoffDate = now()->subYears($years)->format('Y-m-d');
            }

            $maxAllowedCutoff = now()->subYear()->format('Y-m-d');
            if ($cutoffDate > $maxAllowedCutoff) {
                return response()->json([
                    'success' => false,
                    'message' => "Safety Violation: Database logs can only be cleared if they are at least 1 year before today (cutoff date cannot be newer than {$maxAllowedCutoff}).",
                ], 422);
            }

            $result = app(\App\Contracts\LogsRepositoryInterface::class)->pruneLogs(
                $cutoffDate,
                $chunkSize,
                $dryRun,
                $archive
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Handle request of ZKTeco device | Biometric Device
     */
    public function handleDevicePush(Request $request)
    {
        try {
            $rawSn = $request->input('SN') ?? $request->input('sn') ?? $request->query('SN') ?? $request->query('sn') ?? $request->header('SN') ?? $request->header('sn');
            $sn = $rawSn !== null ? trim((string)$rawSn) : null;

            // Detect fingerprint version in push headers, query or body
            $rawBody = (string)$request->getContent();
            $rawQuery = (string)$request->getQueryString();
            $fpVer = null;
            if (preg_match('/(?:~ZKFPVersion|FPVersion|ZKFPVersion)\s*=\s*([0-9]+)/i', $rawBody, $m) ||
                preg_match('/(?:~ZKFPVersion|FPVersion|ZKFPVersion)\s*=\s*([0-9]+)/i', $rawQuery, $m)) {
                $fpVer = ((int)$m[1] === 9) ? 'v9' : 'v10';
            }

            if (!empty($sn) && $sn !== 'Fail!') {
                $device = $this->resolveAndTouchDevice($sn, $request->ip());
                if ($device && $fpVer && $device->fp_version !== $fpVer) {
                    try {
                        if (\Illuminate\Support\Facades\Schema::hasColumn('devices', 'fp_version')) {
                            $device->update(['fp_version' => $fpVer]);
                        }
                    } catch (\Throwable) {
                    }
                }
            }

            // Extract path segment after /iclock/
            $rawPath = $request->route('any') ?? basename($request->path());
            $path = strtolower(explode('/', trim($rawPath, '/'))[0]);

            switch ($path) {
                case 'cdata':
                    return $this->handleCdata($request, $sn);

                case 'fdata':
                    return $this->handleFdata($request, $sn);

                case 'getrequest':
                    return $this->handleGetRequest($request, $sn);

                case 'devicecmd':
                    return $this->handleDeviceCmd($request);

                default:
                    // If no explicit path matched, default to logsService
                    return $this->logsService->storeLog($request);
            }
        } catch (\Throwable $th) {
            Log::channel('device_logs')->error('handleDevicePush error: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }
    }

    /**
     * Handle /iclock/cdata pushes (attendance, user registration, biometric templates)
     */
    protected function handleCdata(Request $request, ?string $sn)
    {
        if ($request->isMethod('GET')) {
            // Handshake / options request
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        $table = strtoupper($request->input('table') ?? $request->query('table', ''));
        $raw = $request->getContent();

        // Check if options push with FPVersion
        if ($table === 'OPTIONS' || str_contains($raw, 'FPVersion') || str_contains($raw, '~ZKFPVersion')) {
            if (preg_match('/(?:~ZKFPVersion|FPVersion|ZKFPVersion)\s*=\s*([0-9]+)/i', $raw, $m)) {
                $fpVer = ((int)$m[1] === 9) ? 'v9' : 'v10';
                if (!empty($sn)) {
                    try {
                        if (\Illuminate\Support\Facades\Schema::hasColumn('devices', 'fp_version')) {
                            Devices::where('serial_number', $sn)->update(['fp_version' => $fpVer]);
                        }
                    } catch (\Throwable) {
                    }
                }
            }
        }

        $device = !empty($sn) ? Devices::where('serial_number', $sn)->first() : null;
        $isHrbliz = $device && (bool)$device->is_hrbliz;

        // User registration push (firmwares send USER, USERINFO, or USERS)
        if (in_array($table, ['USER', 'USERINFO', 'USERS'])) {
            if ($isHrbliz) {
                // HRBLIZ devices only send attendance or DTR.
                // Do not update data or trigger sync broadcasts.
                return response("OK\n", 200)->header('Content-Type', 'text/plain');
            }

            $records = ZkPushParser::parseKeyValues($raw);
            foreach ($records as $record) {
                $pin = ZkPushParser::resolveEmployeePin($record);
                $name = $record['Name'] ?? null;
                $pri = $record['Pri'] ?? $record['Privilege'] ?? null;

                if ($pin) {
                    $isIdentical = Biometrics::isUserIdentical($pin, $record, $isHrbliz);

                    if ($pri !== null && \Illuminate\Support\Facades\Schema::hasTable('biometrics')) {
                        $devAdmin = ((int)$pri === 1 || (int)$pri === 14) ? 1 : 0;
                        $bioRecord = Biometrics::findByDevicePin($pin, $isHrbliz);
                        if ($bioRecord && (int)$bioRecord->privilege !== $devAdmin) {
                            $bioRecord->update(['privilege' => $devAdmin]);
                            $isIdentical = false;
                        }
                    }

                    $incomingGrp = $record['Grp'] ?? $record['grp'] ?? $record['Group'] ?? null;
                    $incomingTz = $record['TZ'] ?? $record['Tz'] ?? $record['Timezone'] ?? null;

                    // Group must be 1 and TZ must be 0000000100000000 (UseOwnTZ=0, TZ1=1) for 24/7 attendance access.
                    // Values like TZ=0, TZ=1 (UseOwnTZ=1, TZ1=0), or TZ=0000000000000000 trigger timezone correction.
                    $isGrpInvalid = ($incomingGrp !== null && trim((string)$incomingGrp) !== '1');
                    $isTzInvalid = ($incomingTz !== null && !\App\Services\BiometricSyncService::isValidAdmsTz((string)$incomingTz));
                    $needsTimezoneFix = $isGrpInvalid || $isTzInvalid;

                    if (!$isIdentical || $needsTimezoneFix) {
                        $queuedCount = (int)$this->syncService->syncUserToAll($sn, $record);
                        RegistrationLogger::logUserRegistration(
                            $pin,
                            $name,
                            $record,
                            $request->ip(),
                            $sn,
                            $queuedCount
                        );
                    }
                }
            }
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        // Biometric template registration push
        if (in_array($table, ['TEMPLATEV10', 'FINGERTMP', 'BIOPHOTO', 'BIODATA', 'FACE', 'USERPIC', 'BIOPIC', 'FINGERTMPV10', 'FP', 'FPDATA', 'TEMPLATE', 'TEMPLATEV9'])) {
            if ($isHrbliz) {
                // HRBLIZ devices only send attendance or DTR.
                return response("OK\n", 200)->header('Content-Type', 'text/plain');
            }

            $records = ZkPushParser::parseKeyValues($raw);
            foreach ($records as $record) {
                $pin = ZkPushParser::resolveEmployeePin($record);
                if (!$pin) continue;

                // A. Face templates (BIODATA, FACE)
                if (in_array($table, ['BIODATA', 'FACE'])) {
                    $bioRecord = Biometrics::findByDevicePin($pin, $isHrbliz);
                    if ($bioRecord) {
                        $bioRecord->update(['face' => json_encode($record)]);
                    }
                    $this->syncService->syncBiometricToAll($sn, 'BIODATA', $record);
                    continue;
                }

                // B. BioPhoto / User picture (BIOPHOTO, USERPIC, BIOPIC)
                if (in_array($table, ['BIOPHOTO', 'USERPIC', 'BIOPIC'])) {
                    $bioRecord = Biometrics::findByDevicePin($pin, $isHrbliz);
                    if ($bioRecord) {
                        $bioRecord->update(['biophoto' => json_encode($record)]);
                    }
                    $this->syncService->syncBiometricToAll($sn, 'BIOPHOTO', $record);
                    continue;
                }

                // C. Fingerprints (FINGERTMP, TEMPLATEV10, etc.)
                $fid = $record['Finger_ID'] ?? $record['FID'] ?? $record['FingerID'] ?? null;
                $size = $record['Size'] ?? strlen($record['Template'] ?? $record['TMP'] ?? '');
                $valid = $record['Valid'] ?? 1;
                $template = $record['Template'] ?? $record['TMP'] ?? null;

                if ($fid !== null && $template) {
                    $isIdentical = Biometrics::isFingerprintIdentical($pin, $fid, $template, $isHrbliz);

                    if (!$isIdentical) {
                        $queuedCount = (int)$this->syncService->syncBiometricToAll($sn, $table, $record);
                        Biometrics::saveFingerprintTemplate(
                            (int)$pin,
                            $fid,
                            $size,
                            $valid,
                            $template,
                            $request->ip(),
                            $sn,
                            $queuedCount,
                            $isHrbliz
                        );
                    }
                }
            }
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        // Attendance and operation logs (ATTLOG, OPERLOG, OPLOG, etc.) - delegate to existing LogsService
        return $this->logsService->storeLog($request);
    }

    /**
     * Handle /iclock/fdata pushes (fingerprint biometric templates)
     */
    protected function handleFdata(Request $request, ?string $sn)
    {
        if ($request->isMethod('GET')) {
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        $device = !empty($sn) ? Devices::where('serial_number', $sn)->first() : null;
        $isHrbliz = $device && (bool)$device->is_hrbliz;

        if ($isHrbliz) {
            // HRBLIZ devices only send attendance or DTR.
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        $raw = $request->getContent();
        $records = ZkPushParser::parseKeyValues($raw);

        foreach ($records as $record) {
            $pin = ZkPushParser::resolveEmployeePin($record);
            $fid = $record['Finger_ID'] ?? $record['FID'] ?? $record['FingerID'] ?? null;
            $size = $record['Size'] ?? strlen($record['Template'] ?? $record['TMP'] ?? '');
            $valid = $record['Valid'] ?? 1;
            $template = $record['Template'] ?? $record['TMP'] ?? null;

            if ($pin && $fid !== null && $template) {
                $isIdentical = Biometrics::isFingerprintIdentical($pin, $fid, $template, $isHrbliz);

                if (!$isIdentical) {
                    $queuedCount = (int)$this->syncService->syncBiometricToAll($sn, 'FINGERTMP', $record);
                    Biometrics::saveFingerprintTemplate(
                        (int)$pin,
                        $fid,
                        $size,
                        $valid,
                        $template,
                        $request->ip(),
                        $sn,
                        $queuedCount,
                        $isHrbliz
                    );
                }
            }
        }

        return response("OK\n", 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Handle /iclock/getrequest polling from devices
     */
    protected function handleGetRequest(Request $request, ?string $sn)
    {
        if (empty($sn)) {
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        $device = Devices::where('serial_number', $sn)
            ->orWhere('ip_address', $sn)
            ->orWhere('ip_address', $request->ip())
            ->first();
        if ($device && $device->isHrblizTerminal() && !$device->canReceiveSync()) {
            // HRBLIZ devices with receiver_by_default = 0 strictly only send attendance or DTR.
            // Never dispatch any commands to update data in the device.
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        // Fetch up to 10 pending commands at a time from file-based command storage
        $commands = $this->commandService->getPendingCommands($sn, 10);

        if (empty($commands)) {
            return response("OK\n", 200)->header('Content-Type', 'text/plain');
        }

        $responseLines = [];
        $sentIds = [];
        foreach ($commands as $cmd) {
            $cmdStr = (string) ($cmd['command'] ?? '');
            // Runtime safeguard: rewrite any stale queued DATA USER commands carrying TZ=1, TZ=0,
            // or TZ=0000000100000000 (which ZKTeco ADMS misparses into TZ:1/0 or TZ:0/64) to TZ=0000000000000000.
            if (str_starts_with($cmdStr, 'DATA USER ') && str_contains($cmdStr, "\tTZ=")) {
                $cmdStr = (string) preg_replace(
                    '/\tTZ=(?:1|0|0000000100000000)(?=\t|$)/i',
                    "\tTZ=" . \App\Services\BiometricSyncService::VALID_ADMS_TZ,
                    $cmdStr
                );
            }
            $responseLines[] = "C:{$cmd['id']}:{$cmdStr}";
            $sentIds[] = $cmd['id'];
        }

        $this->commandService->markCommandsAsSent($sentIds);

        Log::channel('device_logs')->info('Dispatched commands to device', [
            'device_sn' => $sn,
            'count' => count($responseLines),
        ]);

        return response(implode("\n", $responseLines) . "\n", 200)
            ->header('Content-Type', 'text/plain');
    }

    /**
     * Handle /iclock/devicecmd execution results from devices
     */
    protected function handleDeviceCmd(Request $request)
    {
        $raw = $request->getContent();
        $results = ZkPushParser::parseQueryStringLines($raw);

        foreach ($results as $result) {
            if (isset($result['ID'])) {
                $returnCode = (int)($result['Return'] ?? -1);
                $this->commandService->recordCommandAck($result['ID'], $returnCode);

                Log::channel('device_logs')->info('Device command ACK received', [
                    'command_id' => $result['ID'],
                    'return_code' => $returnCode,
                    'status' => $returnCode >= 0 ? 'SUCCESS' : 'FAILED',
                ]);
            }
        }

        return response("OK\n", 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Resolve device by Serial Number or IP address, and auto-register if new.
     */
    protected function resolveAndTouchDevice(string $sn, string $ip): ?Devices
    {
        try {
            // 1. Try matching by Serial Number
            $device = Devices::where('serial_number', $sn)->first();

            if ($device) {
                $device->update([
                    'ip_address'   => $ip,
                    'last_seen_at' => now(),
                    'is_active'    => 1,
                ]);
                return $device;
            }

            // 2. If not matched by SN, match by IP address where SN is null/empty/'Fail!'
            $unboundDevice = Devices::where('ip_address', $ip)
                ->where(function ($q) {
                    $q->whereNull('serial_number')
                        ->orWhere('serial_number', '')
                        ->orWhere('serial_number', 'Fail!');
                })
                ->first();

            if ($unboundDevice) {
                $unboundDevice->update([
                    'serial_number' => $sn,
                    'last_seen_at'  => now(),
                    'is_active'     => 1,
                ]);
                Log::channel('device_logs')->info("Bound serial number {$sn} to existing device [ID: {$unboundDevice->id}, Name: {$unboundDevice->device_name}] at IP {$ip}");
                return $unboundDevice;
            }

            // 3. Completely new device plugged into the network -> Auto-register it
            $nameSuffix = strlen($sn) >= 4 ? substr($sn, -4) : $sn;
            $device = Devices::create([
                'device_name'     => 'Terminal ' . $nameSuffix,
                'serial_number'   => $sn,
                'ip_address'      => $ip,
                'com_key'         => '0',
                'soap_port'       => '80',
                'udp_port'        => '4370',
                'is_active'       => 1,
                'is_registration' => 0,
                'last_seen_at'    => now(),
            ]);

            Log::channel('device_logs')->info("Auto-registered new biometric device [SN: {$sn}, IP: {$ip}]");
            return $device;
        } catch (\Throwable $e) {
            Log::channel('device_logs')->warning("Failed to resolve/register device [SN: {$sn}, IP: {$ip}]: " . $e->getMessage());
            return null;
        }
    }
}
