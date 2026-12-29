<?php

namespace App\Http\Controllers;

use App\Models\Biometrics;
use App\Models\Devices;
use App\Services\BiometricDeviceControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class EmployeeBiometricController extends Controller
{
    public function __construct(
        protected BiometricDeviceControlService $deviceControl
    ) {}

    /**
     * Render the Employees Biometric management page.
     */
    public function index(): View
    {
        return view('biometrics.index');
    }

    /**
     * Fetch employees list, lightweight biometric summary (without heavy Base64 blobs),
     * and available devices in a single fast payload.
     */
    public function data(Request $request): JsonResponse
    {
        try {
            $fresh = $request->boolean('fresh');
            $employees = $this->fetchEmployeeList($fresh);
            $biometrics = $this->fetchBiometricsSummary();
            $devices = $this->fetchDevicesList();

            $registeringDevices = array_values(array_filter(
                $devices,
                fn (array $d) => !empty($d['is_registration'])
            ));

            return response()->json([
                'success' => true,
                'employees' => $employees,
                'biometrics' => $biometrics,
                'devices' => $devices,
                'registering_devices' => $registeringDevices,
            ]);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->error('EmployeeBiometricController::data error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load biometric directory data: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Fetch a single employee's full biometric record (including raw Base64 templates) on-demand.
     */
    public function showRecord(int $biometricId): JsonResponse
    {
        try {
            $columns = [
                'id',
                'biometric_id',
                'name',
                'privilege',
                'biometric',
                'created_at',
                'updated_at',
            ];
            $flags = $this->getSchemaFlags();
            if ($flags['has_hrbliz_col']) {
                $columns[] = 'hrbliz_biometric_id';
            }

            $record = Biometrics::select($columns)->where('biometric_id', $biometricId)->first();

            return response()->json([
                'success' => true,
                'data' => $record,
            ]);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->error('EmployeeBiometricController::showRecord error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch biometric record: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Register / provision an employee to a target registration terminal.
     * Mirrors UMIS BioController::registerBio (without UMIS session PIN check).
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'biometric_id' => ['required', 'integer'],
            'hrbliz_biometric_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'deviceName' => ['nullable', 'string', 'max:255'],
            'privilege' => ['nullable', 'boolean'],
        ]);

        try {
            $biometricId = (int) $validated['biometric_id'];
            $hasHrblizCol = Schema::hasColumn('biometrics', 'hrbliz_biometric_id');
            $hrblizId = array_key_exists('hrbliz_biometric_id', $validated) && $validated['hrbliz_biometric_id'] !== null
                ? (int) $validated['hrbliz_biometric_id']
                : null;
            $name = trim($validated['name']);
            $privilege = !empty($validated['privilege']) ? 1 : 0;
            $devPrivilege = $privilege === 1 ? 14 : 0;

            $targetDevices = $this->resolveTargetRegistrationDevices($validated['deviceName'] ?? null);

            $bioRecord = Biometrics::where('biometric_id', $biometricId)->first();
            if (!$bioRecord) {
                $createData = [
                    'biometric_id' => $biometricId,
                    'name' => $name,
                    'privilege' => $privilege,
                    'biometric' => 'NOT_YET_REGISTERED',
                ];
                if ($hasHrblizCol && $hrblizId !== null) {
                    $createData['hrbliz_biometric_id'] = $hrblizId;
                }
                $bioRecord = Biometrics::create($createData);
            } else {
                $updateData = [
                    'name' => $name,
                    'privilege' => $privilege,
                ];
                if ($hasHrblizCol && $request->has('hrbliz_biometric_id')) {
                    $updateData['hrbliz_biometric_id'] = $hrblizId;
                }
                $bioRecord->update($updateData);
            }

            // 1. Queue DATA USER with dual PIN (PIN and PIN2) + Grp=1 & TZ=0000000000000000 to target registration device(s) ADMS queue
            //    Respects is_hrbliz: is_hrbliz = 1 uses hrbliz_biometric_id (skip if unmapped); is_hrbliz = 0 uses default biometric_id.
            foreach ($targetDevices as $device) {
                if (method_exists($device, 'canReceiveSync') && !$device->canReceiveSync()) {
                    continue;
                }
                $targetPin = $device->resolveSyncPinFor($bioRecord, $biometricId);
                if ($targetPin === null) {
                    continue;
                }
                $userCommand = "DATA USER PIN={$targetPin}\tPIN2={$targetPin}\tName={$name}\tPri={$devPrivilege}\tPasswd=\tCard=0\tGrp=1\tTZ=" . \App\Services\BiometricSyncService::VALID_ADMS_TZ;
                if (!empty($device->serial_number)) {
                    $this->deviceControl->queueAdmsCommand($device->serial_number, $userCommand);
                }

                // 2. Direct SOAP push (preserves existing templates via SetUserInfo without DeleteUser + RefreshDB)
                try {
                    $this->deviceControl->setUserInfoWithoutDelete($device, (string) $targetPin, $name, $devPrivilege);
                } catch (\Throwable) {
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'User profile has been provisioned to device with full access period. Please proceed to device for fingerprint enrollment.',
                'data' => $bioRecord->fresh(),
            ]);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->error('EmployeeBiometricController::register error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to register user biometrics: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Trigger remote fingerprint enrollment on a target device.
     * Mirrors UMIS BioController::startRemoteEnrollment:
     *   1) Queue DATA USER to target device ADMS queue
     *   2) Send instant UDP CMD_STARTENROLL (61)
     *   3) Fallback to ADMS ENROLL_FP ONLY if UDP trigger could not be delivered
     */
    public function startRemoteEnrollment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'biometric_id' => ['required', 'integer'],
            'finger_id' => ['nullable', 'integer', 'min:0', 'max:9'],
            'deviceName' => ['nullable', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $biometricId = (int) $validated['biometric_id'];
            $fingerId = (int) ($validated['finger_id'] ?? 6);
            $deviceName = $validated['deviceName'] ?? null;
            $name = $this->deviceControl->resolveEmployeeName($biometricId, $validated['name'] ?? null);

            $device = $this->resolveSingleDevice($deviceName);
            if (!$device) {
                return response()->json([
                    'success' => false,
                    'message' => 'Registration device not found.',
                ], 404);
            }

            $bio = Biometrics::where('biometric_id', $biometricId)->first();
            $targetPin = $device->resolveSyncPinFor($bio, $biometricId);
            if ($targetPin === null) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot enroll on HRBLIZ device {$device->device_name}: employee has no hrbliz_biometric_id mapped.",
                ], 422);
            }
            $userPriv = $bio?->privilege ?? 0;
            $devicePri = ((int) $userPriv === 1 || (int) $userPriv === 14) ? 14 : 0;

            // Target ONLY this specific device - never broadcast ENROLL_FP to other terminals
            if (!empty($device->serial_number)) {
                $this->deviceControl->queueAdmsCommand(
                    $device->serial_number,
                    "DATA USER PIN={$targetPin}\tPIN2={$targetPin}\tName={$name}\tPri={$devicePri}\tPasswd=\tCard=0\tGrp=1\tTZ=" . \App\Services\BiometricSyncService::VALID_ADMS_TZ
                );
            }

            // 1. Instant real-time UDP trigger
            $udpSuccess = false;
            try {
                $udpSuccess = $this->deviceControl->triggerRemoteEnrollment($device, $targetPin, $fingerId, $name);
            } catch (\Throwable $e) {
                Log::channel('device_logs')->warning('startRemoteEnrollment UDP trigger error: ' . $e->getMessage());
            }

            // 2. Fallback to ADMS ENROLL_FP ONLY if UDP failed (prevents double-beep)
            if (!$udpSuccess && !empty($device->serial_number)) {
                $this->deviceControl->queueAdmsCommand(
                    $device->serial_number,
                    "ENROLL_FP PIN={$targetPin}\tFID={$fingerId}\tRETRY=3\tOVERWRITE=1"
                );
            }

            $message = $udpSuccess
                ? "Enrollment signal sent to {$device->device_name}. Fingerprint screen is active on device."
                : "User profile and enrollment command queued to {$device->device_name}.";

            return response()->json([
                'success' => true,
                'status' => 200,
                'message' => $message,
                'udp_triggered' => $udpSuccess,
                'data' => [
                    'biometric_id' => $biometricId,
                    'finger_id' => $fingerId,
                    'device_name' => $device->device_name,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->error('EmployeeBiometricController::startRemoteEnrollment error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to start remote enrollment: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push selected users to registering devices (ADMS sync + direct TAD push after response).
     */
    public function pushToRegisteringDevices(Request $request): JsonResponse
    {
        $biometricIds = $this->extractBiometricIds($request);
        if (empty($biometricIds)) {
            return response()->json(['success' => false, 'message' => 'No users selected.'], 422);
        }

        try {
            foreach ($biometricIds as $biometricId) {
                $this->deviceControl->syncUserAndTemplatesViaAdms($biometricId);
            }

            $deviceControl = $this->deviceControl;
            dispatch(function () use ($deviceControl, $biometricIds) {
                @set_time_limit(120);
                $regDevices = Devices::where('is_registration', 1)->where('is_active', 1)->get();
                if ($regDevices->isEmpty()) {
                    $regDevices = Devices::where('is_registration', 1)->get();
                }
                foreach ($biometricIds as $biometricId) {
                    $bio = Biometrics::where('biometric_id', $biometricId)->first();
                    if ($bio) {
                        foreach ($regDevices as $device) {
                            $deviceControl->pushUserToDeviceDirect($device, $bio);
                        }
                    }
                }
            })->afterResponse();

            return response()->json([
                'success' => true,
                'message' => 'User data successfully pushed to registering device(s).',
            ]);
        } catch (\Throwable $e) {
            Log::error('pushToRegisteringDevices error', ['exception' => get_class($e), 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            Log::channel('device_logs')->error('pushToRegisteringDevices error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to push users to registering devices: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Pull selected users' biometric templates from registering device(s), merge into DB,
     * and broadcast to all terminals via ADMS + default receiver devices (after response).
     */
    public function pullFromRegisteringDevices(Request $request): JsonResponse
    {
        @set_time_limit(120);

        $biometricIds = $this->extractBiometricIds($request);
        if (empty($biometricIds)) {
            return response()->json(['success' => false, 'message' => 'No users selected.'], 422);
        }

        $targetFingerId = $request->filled('finger_id') ? (int) $request->input('finger_id') : null;

        try {
            $devices = $this->resolveTargetRegistrationDevices($request->input('deviceName'));
            if ($devices->isEmpty()) {
                $devices = Devices::all();
            }

            if ($devices->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No devices available for data pull.',
                ], 400);
            }

            $successCount = 0;
            $failureCount = 0;
            $pulledIds = [];

            foreach ($biometricIds as $biometricId) {
                $fetched = false;

                foreach ($devices as $device) {
                    if ($this->deviceControl->pullUserTemplatesFromDevice($device, $biometricId)) {
                        $fetched = true;
                        $successCount++;
                        $pulledIds[] = $biometricId;

                        // Immediately enforce Group=1, TZ1=0, TZ2=1, TZ3=0 + RefreshDB on the registration device itself
                        // so live test scans on the terminal never show "Invalid time period"
                        try {
                            $pulledBio = Biometrics::where('biometric_id', $biometricId)->first();
                            $resolvedName = $pulledBio?->name ?: $this->deviceControl->resolveEmployeeName($biometricId);
                            $devPri = ($pulledBio && ((int) $pulledBio->privilege === 1 || (int) $pulledBio->privilege === 14)) ? 14 : 0;
                            $this->deviceControl->setUserInfoWithoutDelete($device, (string) $biometricId, $resolvedName, $devPri);
                        } catch (\Throwable) {
                        }

                        // Broadcast newly pulled templates via ADMS queue immediately
                        try {
                            $this->deviceControl->syncUserAndTemplatesViaAdms($biometricId);
                        } catch (\Throwable $syncErr) {
                            Log::channel('device_logs')->warning("ADMS broadcast after pull failed for PIN {$biometricId}: {$syncErr->getMessage()}");
                        }

                        break;
                    }
                }

                // Fallback check: ADMS-only terminals automatically push BIODATA/FINGERTMP to /iclock/cdata
                // right after the 3 scans, so the finger may already be stored in DB even if direct SOAP/TAD is unreachable.
                if (!$fetched && $targetFingerId !== null) {
                    $existingBio = Biometrics::where('biometric_id', $biometricId)->first();
                    if ($existingBio) {
                        $existingTemplates = $this->deviceControl->decodeTemplates($existingBio->biometric);
                        foreach ($existingTemplates as $tmpl) {
                            $fid = $tmpl['Finger_ID'] ?? $tmpl['FID'] ?? null;
                            if ($fid !== null && (int) $fid === $targetFingerId) {
                                $fetched = true;
                                $successCount++;
                                $pulledIds[] = $biometricId;
                                try {
                                    $primaryReg = $devices->first();
                                    if ($primaryReg) {
                                        $devPri = ((int) $existingBio->privilege === 1 || (int) $existingBio->privilege === 14) ? 14 : 0;
                                        $this->deviceControl->setUserInfoWithoutDelete(
                                            $primaryReg,
                                            (string) $biometricId,
                                            $existingBio->name ?: $this->deviceControl->resolveEmployeeName($biometricId),
                                            $devPri
                                        );
                                    }
                                } catch (\Throwable) {
                                }
                                try {
                                    $this->deviceControl->syncUserAndTemplatesViaAdms($biometricId);
                                } catch (\Throwable) {
                                }
                                break;
                            }
                        }
                    }
                }

                if (!$fetched) {
                    $failureCount++;
                }
            }

            // Run the exact `--fix --force` enforcement directly in PHP via BiometricDeviceControlService:
            //   - Queues ADMS DATA USER (Grp=1, TZ=0000000000000000) + templates for all receiver devices
            //   - Probes online devices in parallel via curl_multi (~2s total)
            //   - Immediately enforces SOAP SetUserInfo (Group=1, TZ1=0, TZ2=1, TZ3=0 + RefreshDB),
            //     pushes missing fingerprint slots via SOAP, and cleans ghost slots via ADMS
            // For 1-3 PINs (normal Pull & Save Template), runs synchronously so test scans work immediately.
            // For bulk pulls (>3 PINs), dispatches afterResponse to avoid HTTP timeouts.
            $uniquePulledIds = array_values(array_unique($pulledIds));
            $syncStats = null;
            if (!empty($uniquePulledIds)) {
                $deviceControl = $this->deviceControl;
                if (count($uniquePulledIds) <= 3) {
                    $syncStats = [
                        'online_devices' => 0,
                        'fixed_devices' => 0,
                        'pushed_templates' => 0,
                        'cleaned_ghosts' => 0,
                        'adms_queued' => 0,
                    ];
                    foreach ($uniquePulledIds as $pin) {
                        try {
                            $pinStats = $deviceControl->enforceAndSyncUserAcrossAllDevices((int) $pin, 2);
                            foreach ($syncStats as $k => $v) {
                                $syncStats[$k] += (int) ($pinStats[$k] ?? 0);
                            }
                        } catch (\Throwable $e) {
                            Log::channel('device_logs')->warning("pullFromRegisteringDevices direct --fix enforcement failed for PIN {$pin}: {$e->getMessage()}");
                        }
                    }
                } else {
                    dispatch(function () use ($deviceControl, $uniquePulledIds) {
                        @set_time_limit(180);
                        foreach ($uniquePulledIds as $pin) {
                            try {
                                $deviceControl->enforceAndSyncUserAcrossAllDevices((int) $pin, 2);
                            } catch (\Throwable $e) {
                                Log::channel('device_logs')->warning("pullFromRegisteringDevices background --fix enforcement failed for PIN {$pin}: {$e->getMessage()}");
                            }
                        }
                    })->afterResponse();
                }
            }

            return response()->json([
                'success' => true,
                'message' => $successCount > 0
                    ? 'User biometric templates successfully pulled and saved!'
                    : 'No new fingerprint templates found on device.',
                'stats' => [
                    'successful_fetches' => $successCount,
                    'failed_attempts' => $failureCount,
                ],
                'sync_stats' => $syncStats,
            ]);
        } catch (\Throwable $e) {
            Log::error('pullFromRegisteringDevices error', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            Log::channel('device_logs')->error('pullFromRegisteringDevices error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to pull user biometrics: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push selected users to operating devices (ADMS sync + direct TAD push after response).
     */
    public function pushToOperatingDevices(Request $request): JsonResponse
    {
        $biometricIds = $this->extractBiometricIds($request);
        if (empty($biometricIds)) {
            return response()->json(['success' => false, 'message' => 'No users selected.'], 422);
        }

        try {
            foreach ($biometricIds as $biometricId) {
                $this->deviceControl->syncUserAndTemplatesViaAdms($biometricId);
            }

            $deviceControl = $this->deviceControl;
            dispatch(function () use ($deviceControl, $biometricIds) {
                @set_time_limit(180);
                $operatingDevices = Devices::where('is_registration', 0)->where('is_active', 1)->get();
                if ($operatingDevices->isEmpty()) {
                    $operatingDevices = Devices::where('is_registration', 0)->get();
                }
                foreach ($biometricIds as $biometricId) {
                    $bio = Biometrics::where('biometric_id', $biometricId)->first();
                    if ($bio) {
                        foreach ($operatingDevices as $device) {
                            if (method_exists($device, 'canReceiveSync') && !$device->canReceiveSync()) {
                                continue;
                            }
                            $deviceControl->pushUserToDeviceDirect($device, $bio);
                        }
                    }
                }
            })->afterResponse();

            return response()->json([
                'success' => true,
                'message' => 'User data pushed to operating devices successfully!',
            ]);
        } catch (\Throwable $e) {
            Log::error('pushToOperatingDevices error', ['exception' => get_class($e), 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            Log::channel('device_logs')->error('pushToOperatingDevices error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to push users to operating devices: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Set or unset selected users as Super Admin across all operating devices.
     */
    public function setSuperAdmin(Request $request): JsonResponse
    {
        $biometricIds = $this->extractBiometricIds($request);
        if (empty($biometricIds)) {
            return response()->json(['success' => false, 'message' => 'No users selected.'], 422);
        }

        $unset = (int) $request->input('unset', 0) === 1;
        $newPrivilege = $unset ? 0 : 1;

        try {
            foreach ($biometricIds as $biometricId) {
                $bio = Biometrics::where('biometric_id', $biometricId)->first();
                if ($bio) {
                    // Biometrics::updated observer automatically queues ADMS DATA USER with updated Pri
                    $bio->update(['privilege' => $newPrivilege]);
                }
            }

            $deviceControl = $this->deviceControl;
            dispatch(function () use ($deviceControl, $biometricIds) {
                @set_time_limit(180);
                $activeDevices = Devices::where('is_active', 1)->get();
                if ($activeDevices->isEmpty()) {
                    $activeDevices = Devices::all();
                }
                foreach ($biometricIds as $biometricId) {
                    $bio = Biometrics::where('biometric_id', $biometricId)->first();
                    if ($bio) {
                        foreach ($activeDevices as $device) {
                            if (method_exists($device, 'canReceiveSync') && !$device->canReceiveSync()) {
                                continue;
                            }
                            $deviceControl->pushUserToDeviceDirect($device, $bio);
                        }
                    }
                }
            })->afterResponse();

            return response()->json([
                'success' => true,
                'message' => $unset
                    ? 'Selected users unset as Super Admin on all devices.'
                    : 'Selected users successfully set as Super Admin on all devices.',
            ]);
        } catch (\Throwable $e) {
            Log::error('setSuperAdmin error', ['exception' => get_class($e), 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            Log::channel('device_logs')->error('setSuperAdmin error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update Super Admin settings: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove selected users from all operating devices (ADMS + direct TAD after response).
     */
    public function removeUsersFromDevices(Request $request): JsonResponse
    {
        $biometricIds = $this->extractBiometricIds($request);
        if (empty($biometricIds)) {
            return response()->json(['success' => false, 'message' => 'No users selected.'], 422);
        }

        try {
            foreach ($biometricIds as $biometricId) {
                $bio = Biometrics::where('biometric_id', $biometricId)->first();
                $this->deviceControl->deleteUserViaAdms($biometricId, $bio);
            }

            $deviceControl = $this->deviceControl;
            dispatch(function () use ($deviceControl, $biometricIds) {
                @set_time_limit(180);
                $operatingDevices = Devices::where('is_registration', 0)->where('is_active', 1)->get();
                if ($operatingDevices->isEmpty()) {
                    $operatingDevices = Devices::where('is_registration', 0)->get();
                }
                foreach ($biometricIds as $biometricId) {
                    foreach ($operatingDevices as $device) {
                        if (method_exists($device, 'canReceiveSync') && !$device->canReceiveSync()) {
                            continue;
                        }
                        $deviceControl->deleteUserFromDeviceDirect($device, $biometricId);
                    }
                }
            })->afterResponse();

            return response()->json([
                'success' => true,
                'message' => 'Selected users successfully removed from all operating devices.',
            ]);
        } catch (\Throwable $e) {
            Log::error('removeUsersFromDevices error', ['exception' => get_class($e), 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            Log::channel('device_logs')->error('removeUsersFromDevices error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to remove users from devices: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a single finger template from the Biometrics record and sync deletion to devices.
     * Mirrors UMIS BioMSController::deleteFingerprintTemplate.
     */
    public function deleteFingerprintTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'biometric_id' => ['required', 'integer'],
            'finger_id' => ['required', 'integer', 'min:0', 'max:9'],
        ]);

        try {
            $biometricId = (int) $validated['biometric_id'];
            $fingerId = (int) $validated['finger_id'];

            $bio = Biometrics::where('biometric_id', $biometricId)->first();
            if (!$bio) {
                return response()->json([
                    'success' => false,
                    'message' => "Biometric record not found for biometric_id: {$biometricId}",
                ], 404);
            }

            $templates = $this->deviceControl->decodeTemplates($bio->biometric);
            if (empty($templates)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No biometric templates registered for this employee.',
                ], 400);
            }

            $updatedTemplates = array_values(array_filter($templates, function ($tmpl) use ($fingerId) {
                if (!is_array($tmpl)) {
                    return false;
                }
                $fid = $tmpl['Finger_ID'] ?? $tmpl['FID'] ?? null;

                return $fid !== null && (string) $fid !== (string) $fingerId;
            }));

            $newValue = count($updatedTemplates) > 0
                ? json_encode($updatedTemplates)
                : 'NOT_YET_REGISTERED';

            // Biometrics::updated observer automatically queues ADMS DATA DELETE FINGERTMP
            $bio->update(['biometric' => $newValue]);

            // Immediately clear ONLY this specific finger from reachable devices after HTTP response
            $deviceControl = $this->deviceControl;
            dispatch(function () use ($deviceControl, $biometricId, $fingerId) {
                @set_time_limit(120);
                $activeDevices = Devices::where('is_active', 1)->get();
                foreach ($activeDevices as $device) {
                    $deviceControl->deleteFingerprintTemplateDirect($device, $biometricId, $fingerId);
                }
            })->afterResponse();

            return response()->json([
                'success' => true,
                'status' => 200,
                'message' => "Fingerprint template #{$fingerId} deleted successfully from biometric record and synced to devices.",
                'data' => $bio->fresh(),
            ]);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->error('deleteFingerprintTemplate error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete fingerprint template: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Cache schema table/column existence checks to avoid repeated information_schema queries.
     */
    protected function getSchemaFlags(): array
    {
        return Cache::remember('biometrics_schema_flags_v1', 3600, function () {
            $hasEmployeeProfiles = Schema::hasTable('employee_profiles');
            $hasAssignedAreas = Schema::hasTable('assigned_areas');
            $hasBiometrics = Schema::hasTable('biometrics');

            return [
                'has_employee_profiles' => $hasEmployeeProfiles,
                'has_employee_id_col' => $hasEmployeeProfiles && Schema::hasColumn('employee_profiles', 'employee_id'),
                'has_personal_info' => Schema::hasTable('personal_informations'),
                'has_assigned_areas' => $hasAssignedAreas,
                'has_designations' => $hasAssignedAreas && Schema::hasTable('designations') && Schema::hasColumn('assigned_areas', 'designation_id'),
                'has_divisions' => $hasAssignedAreas && Schema::hasTable('divisions') && Schema::hasColumn('assigned_areas', 'division_id'),
                'has_departments' => $hasAssignedAreas && Schema::hasTable('departments') && Schema::hasColumn('assigned_areas', 'department_id'),
                'has_sections' => $hasAssignedAreas && Schema::hasTable('sections') && Schema::hasColumn('assigned_areas', 'section_id'),
                'has_units' => $hasAssignedAreas && Schema::hasTable('units') && Schema::hasColumn('assigned_areas', 'unit_id'),
                'has_biometrics' => $hasBiometrics,
                'has_hrbliz_col' => $hasBiometrics && Schema::hasColumn('biometrics', 'hrbliz_biometric_id'),
                'has_devices' => Schema::hasTable('devices'),
            ];
        });
    }

    /**
     * Build the employee list matching UMIS EmployeeDTRList (name, biometric_id, job_position, area)
     * in a single optimized SQL query with short-lived caching.
     */
    protected function fetchEmployeeList(bool $fresh = false): array
    {
        $flags = $this->getSchemaFlags();
        if (!$flags['has_employee_profiles']) {
            return [];
        }

        $cacheKey = 'biometrics_employee_list_v1';
        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 60, function () use ($flags) {
            $query = DB::table('employee_profiles as ep')
                ->where('ep.id', '!=', 1);

            if ($flags['has_employee_id_col']) {
                $query->whereNotNull('ep.employee_id');
            }

            $selects = [
                'ep.id',
                'ep.biometric_id',
            ];

            if ($flags['has_personal_info']) {
                $query->leftJoin('personal_informations as pi', 'pi.id', '=', 'ep.personal_information_id');
                $selects[] = 'pi.first_name';
                $selects[] = 'pi.middle_name';
                $selects[] = 'pi.last_name';
                $selects[] = 'pi.name_extension';
            }

            if ($flags['has_assigned_areas']) {
                $latestAreas = DB::table('assigned_areas')
                    ->select('employee_profile_id', DB::raw('MAX(id) as latest_id'))
                    ->groupBy('employee_profile_id');

                $query->leftJoinSub($latestAreas, 'la', function ($join) {
                    $join->on('la.employee_profile_id', '=', 'ep.id');
                });
                $query->leftJoin('assigned_areas as aa', 'aa.id', '=', 'la.latest_id');

                if ($flags['has_designations']) {
                    $query->leftJoin('designations as des', 'des.id', '=', 'aa.designation_id');
                    $selects[] = 'des.name as job_position';
                }
                if ($flags['has_divisions']) {
                    $query->leftJoin('divisions as dv', 'dv.id', '=', 'aa.division_id');
                    $selects[] = 'dv.name as division_name';
                }
                if ($flags['has_departments']) {
                    $query->leftJoin('departments as dp', 'dp.id', '=', 'aa.department_id');
                    $selects[] = 'dp.name as department_name';
                }
                if ($flags['has_sections']) {
                    $query->leftJoin('sections as sc', 'sc.id', '=', 'aa.section_id');
                    $selects[] = 'sc.name as section_name';
                }
                if ($flags['has_units']) {
                    $query->leftJoin('units as un', 'un.id', '=', 'aa.unit_id');
                    $selects[] = 'un.name as unit_name';
                }
            }

            $rows = $query->select($selects)->get();

            $result = [];
            foreach ($rows as $row) {
                $last = trim((string) ($row->last_name ?? ''));
                $first = trim((string) ($row->first_name ?? ''));
                $middle = trim((string) ($row->middle_name ?? ''));
                $ext = trim((string) ($row->name_extension ?? ''));

                if ($last !== '' || $first !== '') {
                    $rightSide = trim($first . ($middle !== '' ? ' ' . $middle : '') . ($ext !== '' ? ' ' . $ext : ''));
                    $fullName = $last !== '' ? ($rightSide !== '' ? "{$last}, {$rightSide}" : $last) : $rightSide;
                } else {
                    $fullName = 'Employee #' . ($row->biometric_id ?? $row->id);
                }

                // Priority matches UMIS EmployeeDTRList: unit > section > department > division
                $area = $row->unit_name
                    ?? $row->section_name
                    ?? $row->department_name
                    ?? $row->division_name
                    ?? null;

                $result[] = [
                    'id' => $row->id,
                    'name' => $fullName,
                    'biometric_id' => $row->biometric_id,
                    'job_position' => $row->job_position ?? null,
                    'area' => $area,
                ];
            }

            usort($result, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

            return $result;
        });
    }

    /**
     * Fetch lightweight biometric records (streams rows via cursor to keep peak memory low
     * while stripping heavy Base64 Template/TMP blobs ~95% payload reduction).
     */
    protected function fetchBiometricsSummary(): array
    {
        $flags = $this->getSchemaFlags();
        if (!$flags['has_biometrics']) {
            return [];
        }

        $hasHrblizCol = $flags['has_hrbliz_col'];
        $selectCols = [
            'id',
            'biometric_id',
            'name',
            'privilege',
            'biometric',
            'created_at',
            'updated_at',
        ];
        if ($hasHrblizCol) {
            $selectCols[] = 'hrbliz_biometric_id';
        }

        $result = [];
        foreach (DB::table('biometrics')->select($selectCols)->cursor() as $row) {
            $raw = $row->biometric;
            $slimBiometric = $raw;

            if (!empty($raw) && $raw !== 'NOT_YET_REGISTERED') {
                $decoded = $this->deviceControl->decodeTemplates($raw);
                if (!empty($decoded)) {
                    $slim = [];
                    foreach ($decoded as $tmpl) {
                        if (!is_array($tmpl)) {
                            continue;
                        }
                        $slim[] = [
                            'Finger_ID' => $tmpl['Finger_ID'] ?? $tmpl['FID'] ?? null,
                            'Size' => $tmpl['Size'] ?? null,
                            'Valid' => $tmpl['Valid'] ?? '1',
                        ];
                    }
                    $slimBiometric = $slim;
                }
            }

            $result[] = [
                'id' => $row->id,
                'biometric_id' => $row->biometric_id,
                'hrbliz_biometric_id' => $hasHrblizCol ? ($row->hrbliz_biometric_id !== null ? (int) $row->hrbliz_biometric_id : null) : null,
                'name' => $row->name,
                'privilege' => (int) ($row->privilege ?? 0),
                'biometric' => $slimBiometric,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        }

        return $result;
    }

    /**
     * Fetch all devices ordered with registration devices first.
     */
    protected function fetchDevicesList(): array
    {
        if (!$this->getSchemaFlags()['has_devices']) {
            return [];
        }

        return Devices::orderByDesc('is_registration')
            ->orderByDesc('is_active')
            ->orderBy('device_name')
            ->get()
            ->map(fn (Devices $d) => [
                'id' => $d->id,
                'device_name' => $d->device_name,
                'ip_address' => $d->ip_address,
                'serial_number' => $d->serial_number,
                'is_registration' => (bool) $d->is_registration,
                'is_active' => (bool) $d->is_active,
                'is_online' => $d->isOnline(),
            ])
            ->values()
            ->all();
    }

    /**
     * Resolve target registration devices by optional device name, falling back to active registration devices.
     */
    protected function resolveTargetRegistrationDevices(?string $deviceName)
    {
        if (!empty($deviceName)) {
            $matched = Devices::where('device_name', $deviceName)
                ->orWhere('ip_address', $deviceName)
                ->orWhere('serial_number', $deviceName)
                ->get();
            if ($matched->isNotEmpty()) {
                return $matched;
            }
        }

        $activeReg = Devices::where('is_registration', 1)->where('is_active', 1)->get();
        if ($activeReg->isNotEmpty()) {
            return $activeReg;
        }

        return Devices::where('is_registration', 1)->get();
    }

    /**
     * Resolve a single target device by name/IP/SN, falling back to first registration or active device.
     */
    protected function resolveSingleDevice(?string $deviceName): ?Devices
    {
        if (!empty($deviceName)) {
            $device = Devices::where('device_name', $deviceName)
                ->orWhere('ip_address', $deviceName)
                ->orWhere('serial_number', $deviceName)
                ->first();
            if ($device) {
                return $device;
            }
        }

        return Devices::where('is_registration', 1)->where('is_active', 1)->first()
            ?? Devices::where('is_registration', 1)->first()
            ?? Devices::where('is_active', 1)->first()
            ?? Devices::first();
    }

    /**
     * Extract normalized integer biometric IDs from request (supports biometricIDs or biometric_ids).
     *
     * @return int[]
     */
    protected function extractBiometricIds(Request $request): array
    {
        $raw = $request->input('biometricIDs', $request->input('biometric_ids', []));
        if (!is_array($raw)) {
            $raw = [$raw];
        }

        $ids = [];
        foreach ($raw as $val) {
            if (is_numeric($val)) {
                $ids[] = (int) $val;
            }
        }

        return array_values(array_unique($ids));
    }
}
