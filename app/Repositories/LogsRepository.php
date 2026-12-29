<?php

namespace App\Repositories;

use App\Contracts\DeviceRepositoryInterface;
use App\Contracts\LogsRepositoryInterface;
use App\Models\Attendance;
use App\Models\AttendanceInformation;
use App\Models\Biometrics;
use App\Models\Devices;
use App\Models\DeviceLogs;
use App\Models\DeviceLogsHrbliz;
use App\Models\EmployeeProfile;
use App\Models\ExternalEmployees;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class LogsRepository implements LogsRepositoryInterface
{

 public function __construct(protected DeviceRepositoryInterface $deviceRepository) {}

    /**
     * Create a new attendance log
     */
    public function createLog(array $data): DeviceLogs
    {
        try {
            $device = !empty($data['ip_address']) ? $this->deviceRepository->findByIP($data['ip_address']) : null;
            if (!$device && !empty($data['serial_number'])) {
                $device = Devices::where('serial_number', $data['serial_number'])->first();
            }
            if (!$device && !empty($data['device_name'])) {
                $device = Devices::where('device_name', $data['device_name'])->first();
            }

            $isHrbliz = isset($data['is_hrbliz'])
                ? (bool)$data['is_hrbliz']
                : (($device && (bool)$device->is_hrbliz)
                    || str_contains(strtoupper((string)($device?->device_name ?? $data['device_name'] ?? '')), 'HRBLIZ'));

            if (isset($data['raw_biometric_id'])) {
                $rawPin = (int)$data['raw_biometric_id'];
                $canonicalBiometricId = (int)$data['biometric_id'];
                $matchedBio = Biometrics::where('biometric_id', $canonicalBiometricId)->first();
                if (!$matchedBio) {
                    $matchedBio = Biometrics::findByDevicePin($rawPin, $isHrbliz);
                    if ($matchedBio && !empty($matchedBio->biometric_id)) {
                        $canonicalBiometricId = (int)$matchedBio->biometric_id;
                    }
                }
            } else {
                $inputPin = (int)$data['biometric_id'];
                $rawPin = $inputPin;
                $canonicalBiometricId = $inputPin;

                // Dynamically compare against hrbliz_biometric_id if HRBLIZ terminal
                $matchedBio = Biometrics::findByDevicePin($inputPin, $isHrbliz);
                if ($matchedBio && !empty($matchedBio->biometric_id)) {
                    $canonicalBiometricId = (int)$matchedBio->biometric_id;
                }
            }

            // Check device type flags
            if ($device && $device->is_registration == 1) {
                // Don't save to Device Logs for registration devices
                return new DeviceLogs();
            }

            if ($device && $device->for_attendance == 1) {
                // Redirect to attendance saving using canonical biometric ID
                $attData = $data;
                $attData['biometric_id'] = $canonicalBiometricId;
                $attData['raw_biometric_id'] = $rawPin;
                $attData['is_hrbliz'] = $isHrbliz;
                $saved = $this->saveForAttendance($attData);
                if ($saved) {
                    return new DeviceLogs();
                }
                // If attendance save failed (e.g. no active attendance event for that date),
                // fall back to saving in DeviceLogs so employee log is NEVER lost!
                Log::channel('attendance_logs')->info('Falling back to DeviceLogs for biometric_id: ' . $canonicalBiometricId);
            }

            $employee = $this->getEmployeeNameAndStatus($canonicalBiometricId);
            $empName = trim((string)($employee['name'] ?? ''));
            $bioName = trim((string)($matchedBio?->name ?? ''));
            $employeeName = ($empName !== '' && strtolower($empName) !== 'unknown')
                ? $empName
                : (($bioName !== '' && strtolower($bioName) !== 'unknown') ? $bioName : 'Unknown');
            $date_time = $data['dtr_date'] . ' ' . $data['dtr_time'];

            $logData = [
                'biometric_id' => $canonicalBiometricId,
                'dtr_date' => $data['dtr_date'],
                'name' => $employeeName,
                'date_time' => $date_time,
                'status' => $data['dtr_type'],
                'is_Shifting' => 0,
                'schedule' => null,
                'active' => 1,
                'device_name' => $device?->device_name ?? 'Unknown',
            ];

            return DB::transaction(function () use ($logData, $isHrbliz) {
                if ($isHrbliz) {
                    return DeviceLogsHrbliz::create($logData);
                }
                return DeviceLogs::create($logData);
            });
        } catch (\Exception $e) {
            Log::error('Error creating log: ' . $e->getMessage());
            throw $e;
        }
    }
    
    public function writeToFile(array $data): void
    {
        $today = now()->format('Y-m-d');
        $fileName = 'device_logs_' . $today . '.txt';

        // File headers
        $header = " -- Device Logs for: " . $today . PHP_EOL;
        $columns = "biometric_id | dtr_date | name | dtr_time | dtr_type | device_name" . PHP_EOL;
        $separator = str_repeat('-', 100) . PHP_EOL;

        try {
            $device = !empty($data['ip_address']) ? $this->deviceRepository->findByIP($data['ip_address']) : null;
            if (!$device && !empty($data['serial_number'])) {
                $device = Devices::where('serial_number', $data['serial_number'])->first();
            }
            if (!$device && !empty($data['device_name'])) {
                $device = Devices::where('device_name', $data['device_name'])->first();
            }

            $isHrbliz = isset($data['is_hrbliz'])
                ? (bool)$data['is_hrbliz']
                : (($device && (bool)$device->is_hrbliz)
                    || str_contains(strtoupper((string)($device?->device_name ?? $data['device_name'] ?? '')), 'HRBLIZ'));

            if (isset($data['raw_biometric_id'])) {
                $rawPin = (int)$data['raw_biometric_id'];
                $canonicalBiometricId = (int)$data['biometric_id'];
                $matchedBio = Biometrics::where('biometric_id', $canonicalBiometricId)->first();
                if (!$matchedBio) {
                    $matchedBio = Biometrics::findByDevicePin($rawPin, $isHrbliz);
                    if ($matchedBio && !empty($matchedBio->biometric_id)) {
                        $canonicalBiometricId = (int)$matchedBio->biometric_id;
                    }
                }
            } else {
                $inputPin = (int)$data['biometric_id'];
                $canonicalBiometricId = $inputPin;

                $matchedBio = Biometrics::findByDevicePin($inputPin, $isHrbliz);
                if ($matchedBio && !empty($matchedBio->biometric_id)) {
                    $canonicalBiometricId = (int)$matchedBio->biometric_id;
                }
            }

            // Check device type flags
            if ($device && $device->is_registration == 1) {
                // Don't write to file for registration devices
                return;
            }

            if ($device && $device->for_attendance == 1) {
                // Just return and don't do anything
                return;
            }

            $employee = $this->getEmployeeNameAndStatus($canonicalBiometricId);
            $empName = trim((string)($employee['name'] ?? ''));
            $bioName = trim((string)($matchedBio?->name ?? ''));
            $employeeName = ($empName !== '' && strtolower($empName) !== 'unknown')
                ? $empName
                : (($bioName !== '' && strtolower($bioName) !== 'unknown') ? $bioName : 'Unknown');

            $logData = [
                'biometric_id' => $canonicalBiometricId,
                'dtr_date' => $data['dtr_date'],
                'name' => $employeeName,
                'dtr_time' => $data['dtr_time'],
                'dtr_type' => $data['dtr_type'],
                'device_name' => $device?->device_name ?? 'Unknown',
            ];

            $format = implode(' | ', array_fill(0, count($logData), '%s'));
            $dataString = vsprintf($format, array_values($logData));

            // Create file with headers if it doesn't exist
            if (!Storage::disk('local')->exists($fileName)) {
                Storage::disk('local')->put($fileName, $header . $separator . $columns . $separator);
            }

            // Append new log entry directly
            Storage::disk('local')->append($fileName, $dataString);
        } catch (\Exception $e) {
            Log::channel('device_logs')->error('SaveLogsLocal :: Error processing record: ' . $e->getMessage());
        }
    }

    public function writeStructuredLog(array $data, ?string $rawLine = null): void
    {
        try {
            $device = !empty($data['ip_address']) ? $this->deviceRepository->findByIP($data['ip_address']) : null;
            if (!$device && !empty($data['serial_number'])) {
                $device = Devices::where('serial_number', $data['serial_number'])->first();
            }
            if (!$device && !empty($data['device_name'])) {
                $device = Devices::where('device_name', $data['device_name'])->first();
            }

            $isHrbliz = isset($data['is_hrbliz'])
                ? (bool)$data['is_hrbliz']
                : (($device && (bool)$device->is_hrbliz)
                    || str_contains(strtoupper((string)($device?->device_name ?? $data['device_name'] ?? '')), 'HRBLIZ'));

            if (isset($data['raw_biometric_id'])) {
                $rawPin = (int)$data['raw_biometric_id'];
                $canonicalBiometricId = (int)$data['biometric_id'];
                $matchedBio = Biometrics::where('biometric_id', $canonicalBiometricId)->first();
                if (!$matchedBio) {
                    $matchedBio = Biometrics::findByDevicePin($rawPin, $isHrbliz);
                    if ($matchedBio && !empty($matchedBio->biometric_id)) {
                        $canonicalBiometricId = (int)$matchedBio->biometric_id;
                    }
                }
            } else {
                $inputPin = (int)$data['biometric_id'];
                $rawPin = $inputPin;
                $canonicalBiometricId = $inputPin;

                $matchedBio = Biometrics::findByDevicePin($inputPin, $isHrbliz);
                if ($matchedBio && !empty($matchedBio->biometric_id)) {
                    $canonicalBiometricId = (int)$matchedBio->biometric_id;
                }
            }

            $employee = $this->getEmployeeNameAndStatus($canonicalBiometricId);
            $empName = trim((string)($employee['name'] ?? ''));
            $bioName = trim((string)($matchedBio?->name ?? ''));
            $employeeName = ($empName !== '' && strtolower($empName) !== 'unknown')
                ? $empName
                : (($bioName !== '' && strtolower($bioName) !== 'unknown') ? $bioName : 'Unknown');

            $logData = [
                'biometric_id' => $canonicalBiometricId,
                'raw_biometric_id' => $rawPin,
                'is_hrbliz' => $isHrbliz,
                'dtr_date' => $data['dtr_date'],
                'name' => $employeeName,
                'dtr_time' => $data['dtr_time'],
                'dtr_type' => $data['dtr_type'],
                'device_name' => $device?->device_name ?? 'Unknown',
                'ip_address' => $data['ip_address'] ?? null,
                'logged_at' => now()->toISOString(),
                'raw_line' => $rawLine,
            ];
            Log::channel('device_logs')->info('Device log entry', $logData);
        } catch (\Exception $e) {
            Log::channel('device_logs')->error('writeStructuredLog :: Error: ' . $e->getMessage());
        }
    }

    /**
     * Check if a log already exists by scanning log files backwards in chunks.
     * Scans current device_logs.log + 2 most recent rotated files without loading them into memory.
     */
    public function logExists(int $biometricId, string $dateTime): bool
    {
        $date = substr($dateTime, 0, 10);
        $time = substr($dateTime, 11, 8);
        $searchPattern = '"biometric_id":"' . $biometricId . '"';
        $searchPatternNumeric = '"biometric_id":' . $biometricId;
        $datePattern = '"dtr_date":"' . $date . '"';
        $timePattern = '"dtr_time":"' . $time . '"';

        $files = glob(storage_path('logs/device_logs*.log'));
        if (!$files) {
            return false;
        }

        usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
        $files = array_slice($files, 0, 3);

        foreach ($files as $file) {
            $handle = @fopen($file, 'rb');
            if (!$handle) {
                continue;
            }

            fseek($handle, 0, SEEK_END);
            $fileSize = ftell($handle);
            $offset = $fileSize;
            $bufferSize = 8192;
            $leftover = '';

            $scannedLines = 0;
            $maxLinesToScan = 2000;

            while ($offset > 0 && $scannedLines < $maxLinesToScan) {
                $readSize = min($bufferSize, $offset);
                $offset -= $readSize;

                fseek($handle, $offset);
                $chunk = fread($handle, $readSize) . $leftover;
                $lines = explode("\n", $chunk);

                // The first element might be an incomplete line if offset > 0
                $leftover = ($offset > 0) ? array_shift($lines) : '';

                // Scan lines in reverse (newest first)
                for ($i = count($lines) - 1; $i >= 0; $i--) {
                    $line = $lines[$i];
                    if ($line === '') {
                        continue;
                    }

                    $scannedLines++;

                    if (strpos($line, 'Device log entry') === false) {
                        continue;
                    }

                    if ((strpos($line, $searchPattern) !== false || strpos($line, $searchPatternNumeric) !== false)
                        && strpos($line, $datePattern) !== false
                        && strpos($line, $timePattern) !== false) {
                        fclose($handle);
                        return true;
                    }
                }
            }

            fclose($handle);
        }

        return false;
    }

    /**
     * Get logs by date range
     */
    public function getLogsByDateRange(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $query = DB::table('attendance_logs');

        if ($dateFrom) {
            $query->where('dtr_date', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->where('dtr_date', '<=', $dateTo);
        }

        return $query->get()->toArray();
    }

     public function getEmployeeNameAndStatus(int $biometricId): array
    {
        $isExternal = ($biometricId >= 8000);
        $name = null;

        if ($isExternal) {
            if (\Illuminate\Support\Facades\Schema::hasTable('external_employees')) {
                $externalEmployee = ExternalEmployees::where('biometric_id', $biometricId)->first();
                if ($externalEmployee) {
                    $name = $externalEmployee->getFullNameAttribute();
                }
            }

            if (empty($name) && \Illuminate\Support\Facades\Schema::hasTable('biometrics')) {
                $name = Biometrics::where('biometric_id', $biometricId)->value('name');
            }

            return [
                'name' => $name,
                'is_external' => true,
            ];
        }

        $profile = EmployeeProfile::where('biometric_id', $biometricId)
            ->whereNull('deleted_at')
            ->whereNull('deactivated_at')
            ->latest('id')
            ->first();

        if (!$profile) {
            $profile = EmployeeProfile::where('biometric_id', $biometricId)
                ->whereNull('deleted_at')
                ->latest('id')
                ->first();
        }

        if ($profile) {
            $name = $profile->personalInformation?->employeeName() ?? $profile->name();
        } elseif (\Illuminate\Support\Facades\Schema::hasTable('external_employees')) {
            $externalEmployee = ExternalEmployees::where('biometric_id', $biometricId)->first();
            if ($externalEmployee) {
                $name = $externalEmployee->getFullNameAttribute();
                $isExternal = true;
            }
        }

        if (empty($name) && \Illuminate\Support\Facades\Schema::hasTable('biometrics')) {
            $name = Biometrics::where('biometric_id', $biometricId)->value('name');
            if ((empty($name) || strtolower(trim((string)$name)) === 'unknown')
                && \Illuminate\Support\Facades\Schema::hasColumn('biometrics', 'hrbliz_biometric_id')) {
                $hrblizBio = Biometrics::where('hrbliz_biometric_id', $biometricId)->first();
                if ($hrblizBio) {
                    if (!empty($hrblizBio->biometric_id) && (int)$hrblizBio->biometric_id !== $biometricId) {
                        $canonicalResult = $this->getEmployeeNameAndStatus((int)$hrblizBio->biometric_id);
                        if (!empty($canonicalResult['name'])) {
                            $name = $canonicalResult['name'];
                            $isExternal = $canonicalResult['is_external'];
                        }
                    }
                    if (empty($name) && !empty($hrblizBio->name)) {
                        $name = $hrblizBio->name;
                    }
                }
            }
        }

        return [
            'name' => $name,
            'is_external' => $isExternal
        ];
    }

    public function saveForAttendance(array $data): bool
    {
        try {
            $device = !empty($data['ip_address']) ? $this->deviceRepository->findByIP($data['ip_address']) : null;
            if (!$device && !empty($data['serial_number'])) {
                $device = Devices::where('serial_number', $data['serial_number'])->first();
            }
            if (!$device && !empty($data['device_name'])) {
                $device = Devices::where('device_name', $data['device_name'])->first();
            }

            $isHrbliz = isset($data['is_hrbliz'])
                ? (bool)$data['is_hrbliz']
                : ($device && (bool)$device->is_hrbliz);

            if (isset($data['raw_biometric_id'])) {
                // Already resolved to canonical ID by caller
                $canonicalBiometricId = (int)$data['biometric_id'];
            } else {
                $inputPin = (int)$data['biometric_id'];
                $canonicalBiometricId = $inputPin;

                $matchedBio = Biometrics::findByDevicePin($inputPin, $isHrbliz);
                if ($matchedBio && !empty($matchedBio->biometric_id)) {
                    $canonicalBiometricId = (int)$matchedBio->biometric_id;
                }
            }
            $data['biometric_id'] = $canonicalBiometricId;

            // 1. Get active attendances
            $activeAttendances = Attendance::where("attendance_key", 1)
                ->get();

            $matchedAttendance = null;

            if ($activeAttendances->isEmpty()) {
                Log::channel('attendance_logs')->error('No active attendance found');
                Log::channel('failed_attendancelogs')->warning('Failed attendance log', [
                    'reason' => 'no_active_attendance',
                    'biometric_id' => $data['biometric_id'],
                    'dtr_date' => $data['dtr_date'],
                    'dtr_time' => $data['dtr_time'],
                    'dtr_type' => $data['dtr_type'] ?? null,
                    'full_data' => $data,
                ]);
                return false;
            }

            // Filter active attendances matching the device date (supports open_date..closing_date,
            // single open_date, or fallback to created_at date for legacy records without open_date)
            $dtrDate = Carbon::parse($data['dtr_date'])->format('Y-m-d');
            $dateMatchedAttendances = $activeAttendances->filter(function ($attendance) use ($dtrDate) {
                $openDate = !empty($attendance->open_date)
                    ? Carbon::parse($attendance->open_date)->format('Y-m-d')
                    : (!empty($attendance->created_at) ? Carbon::parse($attendance->created_at)->format('Y-m-d') : null);

                if (empty($openDate)) {
                    return false;
                }

                $closingDate = !empty($attendance->closing_date)
                    ? Carbon::parse($attendance->closing_date)->format('Y-m-d')
                    : $openDate;

                return $dtrDate >= $openDate && $dtrDate <= $closingDate;
            });

            if ($dateMatchedAttendances->isNotEmpty()) {
                $punchTime = Carbon::parse($data['dtr_time'])->format('H:i:s');

                // Pass 1: Match attendances with an explicit pull time range first (inclusive)
                foreach ($dateMatchedAttendances as $attendance) {
                    if (!empty($attendance->pull_start_time) && !empty($attendance->pull_end_time)) {
                        $startTime = Carbon::parse($attendance->pull_start_time)->format('H:i:s');
                        $endTime = Carbon::parse($attendance->pull_end_time)->format('H:i:s');
                        if ($punchTime >= $startTime && $punchTime <= $endTime) {
                            $matchedAttendance = $attendance;
                            break;
                        }
                    }
                }

                // Pass 2: Fall back to date-only attendances (where pull time range is not set)
                if (!$matchedAttendance) {
                    foreach ($dateMatchedAttendances as $attendance) {
                        if (empty($attendance->pull_start_time) && empty($attendance->pull_end_time)) {
                            $matchedAttendance = $attendance;
                            break;
                        }
                    }
                }
            }

            if (!$matchedAttendance) {
                $failureReason = $dateMatchedAttendances->isNotEmpty()
                    ? 'no_matched_time_range'
                    : 'no_matched_date';

                Log::channel('attendance_logs')->info(
                    $failureReason === 'no_matched_time_range'
                        ? 'No attendance matching device punch time range'
                        : 'No attendance matching device date',
                    [
                        'device_date' => $data['dtr_date'],
                        'device_time' => $data['dtr_time'],
                        'biometric_id' => $data['biometric_id'],
                        'full_data' => $data
                    ]
                );
                Log::channel('failed_attendancelogs')->warning('Failed attendance log', [
                    'reason' => $failureReason,
                    'biometric_id' => $data['biometric_id'],
                    'dtr_date' => $data['dtr_date'],
                    'dtr_time' => $data['dtr_time'],
                    'dtr_type' => $data['dtr_type'] ?? null,
                    'full_data' => $data,
                ]);
                return false;
            }

            // 2. Get employee profile
            $employee = EmployeeProfile::where('biometric_id', $data['biometric_id'])
                ->whereNull('deleted_at')
                ->whereNull('deactivated_at')
                ->latest('id')
                ->first();

            if (!$employee) {
                $employee = EmployeeProfile::where('biometric_id', $data['biometric_id'])
                    ->whereNull('deleted_at')
                    ->latest('id')
                    ->first();
            }

            if (!$employee) {
                Log::channel('attendance_logs')->error('Employee not found', ['biometric_id' => $data['biometric_id']]);
                Log::channel('failed_attendancelogs')->warning('Failed attendance log', [
                    'reason' => 'employee_not_found',
                    'biometric_id' => $data['biometric_id'],
                    'dtr_date' => $data['dtr_date'],
                    'dtr_time' => $data['dtr_time'],
                    'dtr_type' => $data['dtr_type'] ?? null,
                    'full_data' => $data,
                ]);
                return false;
            }

            // Get employee name using existing method
            $employeeNameData = $this->getEmployeeNameAndStatus((int)$data['biometric_id']);
            $employeeName = $employeeNameData['name'] 
                ?? $matchedBio?->name 
                ?? (\Illuminate\Support\Facades\Schema::hasTable('biometrics') ? Biometrics::where('biometric_id', $data['biometric_id'])->value('name') : null)
                ?? 'Unknown';

            $email = null;
            $assignedArea = null;
            if (\Illuminate\Support\Facades\Schema::hasTable('assigned_areas')) {
                try {
                    $assignedArea = $employee->assignArea ?? null;
                } catch (\Throwable) {
                    $assignedArea = null;
                }
            }
            if ($employee->personalInformation && $employee->personalInformation->contact) {
                $email = $employee->personalInformation->contact->email_address ?? null;
            }

            // 3. Get area details
            if (!$assignedArea) {
                $areaDetails = null;
                $sector = null;
            } else {
                $areaInfo = $assignedArea->findDetails();
                $areaDetails = $areaInfo['details'] ?? null;
                $sector = $areaInfo['sector'] ?? null;
            }

            // 4. Save to AttendanceInformation
            $entryDateTime = $data['dtr_date'] . ' ' . $data['dtr_time'];
            $exists = AttendanceInformation::where('biometric_id', $data['biometric_id'])
                ->where('first_entry', $entryDateTime)
                ->exists();

            if ($exists) {
                Log::channel('attendance_logs')->info('Duplicate attendance log skipped', [
                    'biometric_id' => $data['biometric_id'],
                    'first_entry' => $entryDateTime,
                ]);
                return true;
            }

            AttendanceInformation::create([
                'biometric_id' => $data['biometric_id'],
                'name' => $employeeName,
                'area' => $areaDetails ? ($areaDetails->name ?? null) : null,
                'areacode' => $areaDetails ? ($areaDetails->code ?? null) : null,
                'sector' => $sector,
                'first_entry' => $data['dtr_date'] . ' ' . $data['dtr_time'],
                'last_entry' => null,
                'attendances_id' => $matchedAttendance ? $matchedAttendance->id : null,
                'email' => $email
            ]);

            Log::channel('attendance_logs')->info('Attendance saved successfully', [
                'biometric_id' => $data['biometric_id'],
                'attendances_id' => $matchedAttendance ? $matchedAttendance->id : null,
                'device_date' => $data['dtr_date']
            ]);
            return true;
        } catch (\Exception $e) {
            Log::channel('attendance_logs')->error('saveForAttendance :: Error: ' . $e->getMessage(), [
                'data' => $data,
                'trace' => $e->getTraceAsString()
            ]);
            Log::channel('failed_attendancelogs')->warning('Failed attendance log', [
                'reason' => 'save_error',
                'biometric_id' => $data['biometric_id'],
                'dtr_date' => $data['dtr_date'],
                'dtr_time' => $data['dtr_time'],
                'dtr_type' => $data['dtr_type'] ?? null,
                'full_data' => $data,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Prune historical device logs older than a given cutoff date.
     *
     * @param string $cutoffDate Date cutoff (YYYY-MM-DD). Logs with dtr_date < cutoffDate will be pruned.
     * @param int $chunkSize Batch deletion size (default 2000)
     * @param bool $dryRun If true, only count eligible records without deleting
     * @param bool $archive If true, export records to storage/app/archive before deleting
     * @return array Summary of pruned records
     */
    public function pruneLogs(string $cutoffDate, int $chunkSize = 2000, bool $dryRun = false, bool $archive = false): array
    {
        $maxAllowedCutoff = now()->subYear()->format('Y-m-d');
        if ($cutoffDate > $maxAllowedCutoff) {
            throw new \InvalidArgumentException("Safety violation: Database logs can only be cleared if they are at least 1 year before today. The cutoff date ({$cutoffDate}) cannot be newer than {$maxAllowedCutoff}.");
        }

        $startTime = microtime(true);

        $models = [DeviceLogs::class];
        if (\Illuminate\Support\Facades\Schema::hasTable('device_logs_hrbliz')) {
            $models[] = DeviceLogsHrbliz::class;
        }

        $totalEligible = 0;
        foreach ($models as $modelClass) {
            $totalEligible += $modelClass::whereNotNull('dtr_date')
                ->where('dtr_date', '!=', '')
                ->where('dtr_date', '<=', $cutoffDate)
                ->count();
        }

        if ($dryRun || $totalEligible === 0) {
            return [
                'cutoff_date' => $cutoffDate,
                'total_eligible' => $totalEligible,
                'deleted_count' => 0,
                'archived_count' => 0,
                'archive_file' => null,
                'duration_seconds' => round(microtime(true) - $startTime, 2),
                'dry_run' => $dryRun,
            ];
        }

        $archiveFilePath = null;
        $archiveFp = null;

        if ($archive) {
            $dir = storage_path('app/archive');
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $archiveFileName = 'device_logs_archived_before_' . $cutoffDate . '_' . now()->format('Ymd_His') . '.json.gz';
            $archiveFilePath = $dir . DIRECTORY_SEPARATOR . $archiveFileName;
            $archiveFp = gzopen($archiveFilePath, 'w9');
        }

        $deletedCount = 0;
        $archivedCount = 0;

        try {
            foreach ($models as $modelClass) {
                while (true) {
                    // Fetch chunk of IDs and records to delete
                    $records = $modelClass::whereNotNull('dtr_date')
                        ->where('dtr_date', '!=', '')
                        ->where('dtr_date', '<=', $cutoffDate)
                        ->orderBy('id', 'asc')
                        ->limit($chunkSize)
                        ->get();

                    if ($records->isEmpty()) {
                        break;
                    }

                    $ids = $records->pluck('id')->all();

                    // If archiving enabled, stream chunk to compressed archive file
                    if ($archiveFp) {
                        foreach ($records as $record) {
                            gzwrite($archiveFp, json_encode($record->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
                            $archivedCount++;
                        }
                    }

                    // Delete chunk by IDs
                    $deleted = $modelClass::whereIn('id', $ids)->delete();
                    $deletedCount += $deleted;

                    // Tiny sleep between chunks to avoid lock contention
                    if (count($ids) >= $chunkSize) {
                        usleep(10000); // 10ms
                    }
                }
            }
        } finally {
            if ($archiveFp) {
                gzclose($archiveFp);
            }
        }

        $duration = round(microtime(true) - $startTime, 2);

        Log::channel('device_logs')->info("Pruned {$deletedCount} historical device logs from database", [
            'cutoff_date' => $cutoffDate,
            'deleted_count' => $deletedCount,
            'archived_count' => $archivedCount,
            'archive_file' => $archiveFilePath,
            'duration_seconds' => $duration,
        ]);

        return [
            'cutoff_date' => $cutoffDate,
            'total_eligible' => $totalEligible,
            'deleted_count' => $deletedCount,
            'archived_count' => $archivedCount,
            'archive_file' => $archiveFilePath ? basename($archiveFilePath) : null,
            'archive_path' => $archiveFilePath,
            'duration_seconds' => $duration,
            'dry_run' => false,
        ];
    }
}
