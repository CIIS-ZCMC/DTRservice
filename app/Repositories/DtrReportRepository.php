<?php

namespace App\Repositories;

use App\Contracts\DtrReportRepositoryInterface;
use App\Models\Biometrics;
use App\Models\DeviceLogs;
use App\Models\DeviceLogsHrbliz;
use App\Models\LeaveApplication;
use App\Models\OfficialBusinessApplication;
use App\Models\OfficialTimeApplication;
use App\Models\CtoApplication;
use App\Models\ExternalEmployeeApplication;
use App\Models\TimeAdjustment;
use App\Models\Holiday;
use Illuminate\Support\Facades\DB;

class DtrReportRepository implements DtrReportRepositoryInterface
{
    /**
     * Get DTR data for an employee within a date range
     */
    public function getEmployeeDtrData(int $biometricId, string $dateFrom, string $dateTo): array
    {
        $isExternal = ($biometricId >= 8000);

        if ($isExternal) {
            $employee = Biometrics::where('biometric_id', $biometricId)
                ->with('externalProfile')
                ->first();
            $hasInternal = false;
        } else {
            $employee = Biometrics::where('biometric_id', $biometricId)
                ->with('employeeProfile', 'externalProfile')
                ->first();
            $hasInternal = \App\Models\EmployeeProfile::where('biometric_id', $biometricId)
                ->whereNull('deleted_at')
                ->exists();
        }

        $hasExternal = \App\Models\ExternalEmployee::where('biometric_id', $biometricId)->exists();

        if (!$employee && !$hasInternal && !$hasExternal) {
            return [];
        }

        $stdLogs = DeviceLogs::where('biometric_id', $biometricId)
            ->whereBetween('dtr_date', [$dateFrom, $dateTo])
            ->get();

        $hrbLogs = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('device_logs_hrbliz')) {
            $hrbLogs = DeviceLogsHrbliz::where('biometric_id', $biometricId)
                ->whereBetween('dtr_date', [$dateFrom, $dateTo])
                ->get();
        }

        $logs = $stdLogs->concat($hrbLogs)
            ->sortBy(fn($x) => $x->dtr_date . ' ' . $x->date_time)
            ->values()
            ->toArray();

        // Batch-fetch all schedules for the date range
        $scheduleMap = $this->batchGetSchedules($employee, $dateFrom, $dateTo, $biometricId);

        // Group logs by date and include schedule/time_shift
        $records = [];
        foreach ($logs as $log) {
            $date = $log['dtr_date'];
            if (!isset($records[$date])) {
                $schedule = $scheduleMap[$date] ?? null;
                $records[$date] = [
                    'date' => $date,
                    'device_logs' => [],
                    'schedule' => $schedule,
                    'time_shift' => ($schedule && !($schedule instanceof \App\Models\ExternalSchedule)) ? $schedule->timeShift : null,
                ];
            }
            $records[$date]['device_logs'][] = $log;
        }

        // Fill missing dates in the range
        $period = new \DatePeriod(
            new \DateTime($dateFrom),
            new \DateInterval('P1D'),
            (new \DateTime($dateTo))->modify('+1 day')
        );

        foreach ($period as $dt) {
            $date = $dt->format('Y-m-d');
            if (!isset($records[$date])) {
                $schedule = $scheduleMap[$date] ?? null;
                $records[$date] = [
                    'date' => $date,
                    'device_logs' => [],
                    'schedule' => $schedule,
                    'time_shift' => ($schedule && !($schedule instanceof \App\Models\ExternalSchedule)) ? $schedule->timeShift : null,
                ];
            }
        }

        ksort($records);

        $employeeName = 'Unknown';
        $department = 'N/A';
        $employeeProfileId = null;

        if ($isExternal) {
            if ($employee && $employee->externalProfile) {
                $employeeName = trim(($employee->externalProfile->first_name ?? '') . ' ' . ($employee->externalProfile->last_name ?? '')) ?: 'Unknown';
                $department = $employee->externalProfile->department ?? 'N/A';
            } else {
                $externalEmployee = \App\Models\ExternalEmployee::where('biometric_id', $biometricId)->first();
                if ($externalEmployee) {
                    $employeeName = trim(($externalEmployee->first_name ?? '') . ' ' . ($externalEmployee->last_name ?? '')) ?: 'Unknown';
                    $department = $externalEmployee->department ?? 'N/A';
                } elseif ($employee && !empty($employee->name)) {
                    $employeeName = $employee->name;
                }
            }
        } else {
            // Try getting active/latest internal profile
            $internalProfile = \App\Models\EmployeeProfile::where('biometric_id', $biometricId)
                ->whereNull('deleted_at')
                ->whereNull('deactivated_at')
                ->latest('id')
                ->first();

            if (!$internalProfile) {
                $internalProfile = \App\Models\EmployeeProfile::where('biometric_id', $biometricId)
                    ->whereNull('deleted_at')
                    ->latest('id')
                    ->first();
            }

            if ($internalProfile) {
                $employeeName = $internalProfile->personalInformation?->employeeName() ?? $internalProfile->name() ?? 'Unknown';
                $department = $internalProfile->assignArea?->area_name ?? 'N/A';
                $employeeProfileId = $internalProfile->id;
            } elseif ($employee && !empty($employee->name)) {
                $employeeName = $employee->name;
            }
        }

        return [
            'employee' => [
                'biometric_id' => $biometricId,
                'name' => $employeeName,
                'department' => $department,
                'employee_profile_id' => $employeeProfileId,
            ],
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'records' => array_values($records),
        ];
    }

    /**
     * Batch-fetch all schedules for a date range, indexed by date
     */
    private function batchGetSchedules($employee, string $dateFrom, string $dateTo, ?int $biometricId = null): array
    {
        $map = [];
        $bioId = $biometricId ?? ($employee?->biometric_id);
        $isExternal = ($bioId !== null && $bioId >= 8000);

        if (!$isExternal) {
            $profileIds = \App\Models\EmployeeProfile::where('biometric_id', $bioId)
                ->whereNull('deleted_at')
                ->pluck('id')
                ->toArray();

            if (!empty($profileIds)) {
                $schedules = \App\Models\Schedule::whereBetween('date', [$dateFrom, $dateTo])
                    ->whereNull('deleted_at')
                    ->whereHas('employeeSchedules', function ($query) use ($profileIds) {
                        $query->whereIn('employee_profile_id', $profileIds);
                    })
                    ->with('timeShift')
                    ->orderBy('id', 'asc')
                    ->get()
                    ->keyBy('date');

                foreach ($schedules as $date => $schedule) {
                    $map[$date] = $schedule;
                }
                return $map;
            }
        }

        if ($employee && $employee->externalProfile) {
            // External profiles use getSchedules per date — fetch all dates
            $period = new \DatePeriod(
                new \DateTime($dateFrom),
                new \DateInterval('P1D'),
                (new \DateTime($dateTo))->modify('+1 day')
            );
            foreach ($period as $dt) {
                $date = $dt->format('Y-m-d');
                $schedule = $employee->getSchedules($date);
                if ($schedule) {
                    $map[$date] = $schedule;
                }
            }
        } else {
            $externalEmployee = \App\Models\ExternalEmployee::where('biometric_id', $bioId)->first();
            if ($externalEmployee) {
                $period = new \DatePeriod(
                    new \DateTime($dateFrom),
                    new \DateInterval('P1D'),
                    (new \DateTime($dateTo))->modify('+1 day')
                );
                foreach ($period as $dt) {
                    $date = $dt->format('Y-m-d');
                    $schedule = \App\Models\ExternalSchedule::where('external_employee_id', $externalEmployee->id)
                        ->where('dtr_date', $date)
                        ->first();
                    if ($schedule) {
                        $map[$date] = $schedule;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Get employee schedule for a specific date
     */
    private function getEmployeeSchedule(int $biometricId, string $date, ?\App\Models\Biometrics $employee = null)
    {
        if ($biometricId >= 8000) {
            if ($employee === null) {
                $employee = Biometrics::where('biometric_id', $biometricId)
                    ->with('externalProfile')
                    ->first();
            }

            if ($employee && $employee->externalProfile) {
                return $employee->getSchedules($date);
            }

            $externalEmployee = \App\Models\ExternalEmployee::where('biometric_id', $biometricId)->first();
            if ($externalEmployee) {
                return \App\Models\ExternalSchedule::where('external_employee_id', $externalEmployee->id)
                    ->where('dtr_date', $date)
                    ->first();
            }

            return null;
        }

        $profileIds = \App\Models\EmployeeProfile::where('biometric_id', $biometricId)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->toArray();

        if (!empty($profileIds)) {
            return \App\Models\Schedule::where('date', $date)
                ->whereNull('deleted_at')
                ->whereHas('employeeSchedules', function ($query) use ($profileIds) {
                    $query->whereIn('employee_profile_id', $profileIds);
                })
                ->with('timeShift')
                ->orderBy('id', 'desc')
                ->first();
        }

        if ($employee === null) {
            $employee = Biometrics::where('biometric_id', $biometricId)
                ->with('externalProfile')
                ->first();
        }

        if ($employee && $employee->externalProfile) {
            return $employee->getSchedules($date);
        }

        $externalEmployee = \App\Models\ExternalEmployee::where('biometric_id', $biometricId)->first();
        if ($externalEmployee) {
            return \App\Models\ExternalSchedule::where('external_employee_id', $externalEmployee->id)
                ->where('dtr_date', $date)
                ->first();
        }

        return null;
    }

    /**
     * Get time shift for a specific date
     */
    private function getTimeShiftByDate(int $biometricId, string $date)
    {
        $schedule = $this->getEmployeeSchedule($biometricId, $date);

        if (!$schedule) {
            return null;
        }

        if ($schedule instanceof \App\Models\ExternalSchedule) {
            return null;
        }

        return $schedule->timeShift;
    }

    /**
     * Batch-fetch all applications for a date range, indexed by date
     */
    private function batchGetApplications(?int $employeeProfileId, string $dateFrom, string $dateTo): array
    {
        $empty = [
            'has_leave' => [],
            'has_ob' => [],
            'has_ot' => [],
            'has_cto' => [],
            'has_ta' => null,
        ];

        if (!$employeeProfileId) {
            $map = [];
            $period = new \DatePeriod(
                new \DateTime($dateFrom),
                new \DateInterval('P1D'),
                (new \DateTime($dateTo))->modify('+1 day')
            );
            foreach ($period as $dt) {
                $map[$dt->format('Y-m-d')] = $empty;
            }
            return $map;
        }

        $profile = \App\Models\EmployeeProfile::find($employeeProfileId);
        $profileIds = ($profile && $profile->biometric_id)
            ? \App\Models\EmployeeProfile::where('biometric_id', $profile->biometric_id)->whereNull('deleted_at')->pluck('id')->toArray()
            : [$employeeProfileId];

        if (empty($profileIds)) {
            $profileIds = [$employeeProfileId];
        }

        $leaveApps = LeaveApplication::with('leaveType')
            ->whereIn('employee_profile_id', $profileIds)
            ->where('status', 'received')
            ->whereDate('date_from', '<=', $dateTo)
            ->whereDate('date_to', '>=', $dateFrom)
            ->get();

        $obApps = OfficialBusinessApplication::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereDate('date_from', '<=', $dateTo)
            ->whereDate('date_to', '>=', $dateFrom)
            ->get();

        $otApps = OfficialTimeApplication::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereDate('date_from', '<=', $dateTo)
            ->whereDate('date_to', '>=', $dateFrom)
            ->get();

        $ctoApps = CtoApplication::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->get();

        $timeAdjustments = TimeAdjustment::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->get()
            ->keyBy('date');

        // Index by date
        $map = [];
        $period = new \DatePeriod(
            new \DateTime($dateFrom),
            new \DateInterval('P1D'),
            (new \DateTime($dateTo))->modify('+1 day')
        );
        foreach ($period as $dt) {
            $date = $dt->format('Y-m-d');
            $map[$date] = [
                'has_leave' => $leaveApps->filter(fn($a) => $date >= substr($a->date_from, 0, 10) && $date <= substr($a->date_to, 0, 10))->values()->map(fn($a) => array_merge($a->toArray(), [
                    'leavetype' => $a->leaveType?->name ?? '',
                    'reason' => $a->reason ?? '',
                ]))->toArray(),
                'has_ob' => $obApps->filter(fn($a) => $date >= substr($a->date_from, 0, 10) && $date <= substr($a->date_to, 0, 10))->values()->toArray(),
                'has_ot' => $otApps->filter(fn($a) => $date >= substr($a->date_from, 0, 10) && $date <= substr($a->date_to, 0, 10))->values()->toArray(),
                'has_cto' => $ctoApps->filter(fn($a) => $a->date === $date)->values()->toArray(),
                'has_ta' => $timeAdjustments->has($date) ? $timeAdjustments->get($date)->toArray() : null,
            ];
        }

        return $map;
    }

    /**
     * Batch-fetch ExternalPortal Day Application marks for a date range, indexed by date.
     * Strictly used for external employees (biometric_id >= 8000); never affects internal employees.
     */
    private function batchGetExternalApplications(?\App\Models\Biometrics $employeeModel, int $biometricId, string $dateFrom, string $dateTo): array
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::connection('external_db')->hasTable('external_employee_applications')) {
                return [];
            }

            $externalEmployeeId = $employeeModel?->externalProfile?->id;

            if (!$externalEmployeeId) {
                $externalEmployeeId = \App\Models\ExternalEmployee::where('biometric_id', $biometricId)->value('id');
            }

            if (!$externalEmployeeId && \Illuminate\Support\Facades\Schema::connection('external_db')->hasTable('external_employees')) {
                $externalEmployeeId = DB::connection('external_db')
                    ->table('external_employees')
                    ->where('biometric_id', $biometricId)
                    ->value('id');
            }

            if (!$externalEmployeeId) {
                return [];
            }

            $apps = ExternalEmployeeApplication::where('external_employee_id', $externalEmployeeId)
                ->whereBetween('dtr_date', [$dateFrom, $dateTo])
                ->get();

            $map = [];
            foreach ($apps as $app) {
                $dateKey = substr((string) $app->dtr_date, 0, 10);
                $map[$dateKey] = [
                    'id' => $app->id,
                    'application_type' => $app->application_type,
                    'custom_label' => $app->custom_label,
                    'print_label' => $app->print_label,
                ];
            }

            return $map;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Failed loading external_employee_applications for PIN {$biometricId}: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Batch-fetch all holidays for a date range, indexed by date
     */
    private function batchGetHolidays(string $dateFrom, string $dateTo): array
    {
        // Extract all month-day combinations in the range
        $period = new \DatePeriod(
            new \DateTime($dateFrom),
            new \DateInterval('P1D'),
            (new \DateTime($dateTo))->modify('+1 day')
        );
        $monthDays = [];
        foreach ($period as $dt) {
            $monthDays[] = $dt->format('m-d');
        }
        $monthDays = array_unique($monthDays);

        $holidays = Holiday::whereIn('month_day', $monthDays)->get()->keyBy('month_day');

        $map = [];
        foreach ($period as $dt) {
            $date = $dt->format('Y-m-d');
            $monthDay = $dt->format('m-d');
            $holiday = $holidays->get($monthDay);
            $map[$date] = $holiday ? ['description' => $holiday->description] : null;
        }

        return $map;
    }

    /**
     * Get approved applications for an internal employee on a specific date
     */
    private function getApplications(?int $employeeProfileId, string $date): array
    {
        $empty = [
            'has_leave' => [],
            'has_ob' => [],
            'has_ot' => [],
            'has_cto' => [],
            'has_ta' => null,
        ];

        if (!$employeeProfileId) {
            return $empty;
        }

        $profile = \App\Models\EmployeeProfile::find($employeeProfileId);
        $profileIds = ($profile && $profile->biometric_id)
            ? \App\Models\EmployeeProfile::where('biometric_id', $profile->biometric_id)->whereNull('deleted_at')->pluck('id')->toArray()
            : [$employeeProfileId];

        if (empty($profileIds)) {
            $profileIds = [$employeeProfileId];
        }

        $leaveApps = LeaveApplication::with('leaveType')
            ->whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereDate('date_from', '<=', $date)
            ->whereDate('date_to', '>=', $date)
            ->get()
            ->map(fn($a) => array_merge($a->toArray(), [
                'leavetype' => $a->leaveType?->name ?? '',
                'reason' => $a->reason ?? '',
            ]))
            ->toArray();

        $obApps = OfficialBusinessApplication::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereDate('date_from', '<=', $date)
            ->whereDate('date_to', '>=', $date)
            ->get()
            ->toArray();

        $otApps = OfficialTimeApplication::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereDate('date_from', '<=', $date)
            ->whereDate('date_to', '>=', $date)
            ->get()
            ->toArray();

        $ctoApps = CtoApplication::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereDate('date', $date)
            ->get()
            ->toArray();

        $timeAdjustment = TimeAdjustment::whereIn('employee_profile_id', $profileIds)
            ->where('status', 'approved')
            ->whereDate('date', $date)
            ->first();

        return [
            'has_leave' => $leaveApps,
            'has_ob' => $obApps,
            'has_ot' => $otApps,
            'has_cto' => $ctoApps,
            'has_ta' => $timeAdjustment ? $timeAdjustment->toArray() : null,
        ];
    }

    /**
     * Get holiday for a specific date (matches by month-day)
     */
    private function getHoliday(string $date): ?array
    {
        $monthDay = substr($date, 5, 5); // Extract MM-DD from Y-m-d

        $holiday = Holiday::where('month_day', $monthDay)->first();

        return $holiday ? ['description' => $holiday->description] : null;
    }

    /**
     * Build schedule data array, rearranging slots if no second_in/second_out
     */
    private function buildScheduleData(\App\Models\Schedule $schedule, \App\Models\TimeShifts $timeShift): array
    {
        $hasSecondIn = $timeShift->second_in !== null && $timeShift->second_in !== '';
        $hasSecondOut = $timeShift->second_out !== null && $timeShift->second_out !== '';

        if (!$hasSecondIn && !$hasSecondOut) {
            $isCrossMidnight = $timeShift->first_in !== null
                && $timeShift->first_out !== null
                && ($timeShift->first_in > $timeShift->first_out || $timeShift->first_in === $timeShift->first_out);

            return [
                'scheduleDate' => $schedule->date,
                'first_entry' => $timeShift->first_in ?? null,
                'second_entry' => null,
                'third_entry' => null,
                'last_entry' => $timeShift->first_out ?? null,
                'total_hours' => 8,
                'arrival_departure' => null,
                'is_cross_midnight' => $isCrossMidnight,
            ];
        }

        $firstEntry = $timeShift->first_in ?? null;
        $lastEntry = $timeShift->second_out ?? null;
        $isCrossMidnight = $firstEntry !== null && $lastEntry !== null && ($firstEntry > $lastEntry || $firstEntry === $lastEntry);

        return [
            'scheduleDate' => $schedule->date,
            'first_entry' => $firstEntry,
            'second_entry' => $timeShift->first_out ?? null,
            'third_entry' => $timeShift->second_in ?? null,
            'last_entry' => $lastEntry,
            'total_hours' => 8,
            'arrival_departure' => null,
            'is_cross_midnight' => $isCrossMidnight,
        ];
    }

    /**
     * Build schedule data array from ExternalSchedule model
     */
    private function buildExternalScheduleData(\App\Models\ExternalSchedule $schedule): array
    {
        $hasSecondIn = $schedule->second_in !== null && $schedule->second_in !== '';
        $hasSecondOut = $schedule->second_out !== null && $schedule->second_out !== '';

        if (!$hasSecondIn && !$hasSecondOut) {
            $isCrossMidnight = $schedule->first_in !== null
                && $schedule->first_out !== null
                && ($schedule->first_in > $schedule->first_out || $schedule->first_in === $schedule->first_out);

            return [
                'scheduleDate' => $schedule->dtr_date,
                'first_entry' => $schedule->first_in ?? null,
                'second_entry' => null,
                'third_entry' => null,
                'last_entry' => $schedule->first_out ?? null,
                'total_hours' => 8,
                'arrival_departure' => null,
                'is_cross_midnight' => $isCrossMidnight,
            ];
        }

        $firstEntry = $schedule->first_in ?? null;
        $lastEntry = $schedule->second_out ?? null;
        $isCrossMidnight = $firstEntry !== null && $lastEntry !== null && ($firstEntry > $lastEntry || $firstEntry === $lastEntry);

        return [
            'scheduleDate' => $schedule->dtr_date,
            'first_entry' => $firstEntry,
            'second_entry' => $schedule->first_out ?? null,
            'third_entry' => $schedule->second_in ?? null,
            'last_entry' => $lastEntry,
            'total_hours' => 8,
            'arrival_departure' => null,
            'is_cross_midnight' => $isCrossMidnight,
        ];
    }

    /**
     * Format time from 24-hour to 12-hour AM/PM format
     */
    private function formatTime(?string $time): ?string
    {
        if (!$time) {
            return null;
        }

        return date('h:i A', strtotime($time));
    }

    /**
     * Match device logs to schedule slots based on nearest time proximity
     */
    private function matchLogsToScheduleSlots(array $deviceLogs, array $schedule, string $date): array
    {
        if (empty($deviceLogs) || empty($schedule)) {
            return [
                'first_in' => null,
                'first_out' => null,
                'second_in' => null,
                'second_out' => null,
            ];
        }

        $isCrossMidnight = !empty($schedule['is_cross_midnight']);

        // Parse schedule times into full datetime strings (skip null entries)
        $firstInTime = $schedule['first_entry'] ?? null;
        $firstOutTime = $schedule['second_entry'] ?? null;
        $secondInTime = $schedule['third_entry'] ?? null;
        $secondOutTime = $schedule['last_entry'] ?? null;

        // Detect PM schedule (first_entry >= 12:00)
        $isPmSchedule = $firstInTime !== null && $firstInTime >= '12:00:00';

        // Track used logs to prevent the same log from matching multiple slots
        $usedLogs = [];
        $availableLogs = $deviceLogs;

        // Find closest log for each schedule slot (skip if schedule time is null)
        if ($isPmSchedule) {
            // PM schedule: first_in/first_out match AM logs only (for cross-midnight leftovers)
            // second_in matches against first_entry, second_out against last_entry
            $firstIn = $isCrossMidnight ? $this->findClosestLog($availableLogs, $date . ' 08:00:00', '00:00:00', '12:00:00') : null;
            if ($firstIn) { $usedLogs[] = $firstIn; $availableLogs = array_filter($availableLogs, fn($l) => $l['date_time'] !== $firstIn); }

            $firstOut = $isCrossMidnight ? $this->findClosestLog($availableLogs, $date . ' 12:00:00', '00:00:00', '13:00:00') : null;
            if ($firstOut) { $usedLogs[] = $firstOut; $availableLogs = array_filter($availableLogs, fn($l) => $l['date_time'] !== $firstOut); }

            $secondIn = $firstInTime ? $this->findClosestLog($availableLogs, $date . ' ' . $firstInTime) : null;
            if ($secondIn) { $usedLogs[] = $secondIn; $availableLogs = array_filter($availableLogs, fn($l) => $l['date_time'] !== $secondIn); }

            $secondOut = ($secondOutTime && !$isCrossMidnight) ? $this->findClosestLog($availableLogs, $date . ' ' . $secondOutTime) : null;

            $matched = [
                'first_in' => $firstIn,
                'first_out' => $firstOut,
                'second_in' => $secondIn,
                'second_out' => $secondOut,
            ];
        } else {
            $hasBreak = $firstOutTime !== null && $secondInTime !== null;

            if ($hasBreak) {
                $firstIn = $firstInTime ? $this->findClosestLog($availableLogs, $date . ' ' . $firstInTime) : null;
                if ($firstIn) {
                    $firstInTs = strtotime($firstIn);
                    $availableLogs = array_values(array_filter($availableLogs, fn($l) => $l['date_time'] !== $firstIn && abs(strtotime($l['date_time']) - $firstInTs) >= 60));
                }

                $secondOut = ($secondOutTime && !$isCrossMidnight) ? $this->findClosestLog($availableLogs, $date . ' ' . $secondOutTime) : null;
                if ($secondOut) {
                    $secondOutTs = strtotime($secondOut);
                    $availableLogs = array_values(array_filter($availableLogs, fn($l) => $l['date_time'] !== $secondOut && abs(strtotime($l['date_time']) - $secondOutTs) >= 60));
                }

                // Remaining logs are candidates for break slots (first_out and second_in)
                $breakLogs = array_values($availableLogs);
                usort($breakLogs, fn($a, $b) => strcmp($a['date_time'], $b['date_time']));

                $targetOutTs = strtotime($date . ' ' . $firstOutTime);
                $targetInTs = strtotime($date . ' ' . $secondInTime);

                // Filter break candidates: must be within 12600s (3.5 hours) threshold of first_out or second_in
                $candidates = array_values(array_filter($breakLogs, function ($log) use ($targetOutTs, $targetInTs) {
                    $logTs = strtotime($log['date_time']);
                    $diffOut = abs($logTs - $targetOutTs);
                    $diffIn = abs($logTs - $targetInTs);
                    return $diffOut <= 12600 || $diffIn <= 12600;
                }));

                $firstOut = null;
                $secondIn = null;

                // If second_out was not matched within the normal 3.5h window of second_outTime,
                // check if the last candidate is an early out (e.g., 8-12, 1-5 schedule with logs
                // 07:29, 12:11, 12:25, 01:10 -> 01:10 is early second_out, not second_in).
                if ($secondOut === null && $secondOutTime && !$isCrossMidnight && count($candidates) >= 3) {
                    $distinctCandidates = [];
                    foreach ($candidates as $cand) {
                        $candTs = strtotime($cand['date_time']);
                        if (empty($distinctCandidates) || ($candTs - strtotime(end($distinctCandidates)['date_time'])) >= 60) {
                            $distinctCandidates[] = $cand;
                        }
                    }

                    if (count($distinctCandidates) >= 3) {
                        $lastCand = end($distinctCandidates);
                        $prevCand = $distinctCandidates[count($distinctCandidates) - 2];
                        $lastCandTs = strtotime($lastCand['date_time']);
                        $prevCandTs = strtotime($prevCand['date_time']);
                        $schedOutTs = strtotime($date . ' ' . $secondOutTime);

                        if (($lastCandTs - $prevCandTs) >= 180 && $lastCandTs <= $schedOutTs) {
                            $secondOut = $lastCand['date_time'];
                            $candidates = array_values(array_filter($candidates, fn($c) => strtotime($c['date_time']) < $lastCandTs));
                        }
                    }
                }

                if (count($candidates) === 1) {
                    $logTs = strtotime($candidates[0]['date_time']);
                    $diffOut = abs($logTs - $targetOutTs);
                    $diffIn = abs($logTs - $targetInTs);

                    if ($diffOut <= $diffIn && $diffOut <= 12600) {
                        $firstOut = $candidates[0]['date_time'];
                    } elseif ($diffIn <= 12600) {
                        $secondIn = $candidates[0]['date_time'];
                    }
                } elseif (count($candidates) >= 2) {
                    if (count($candidates) === 2) {
                        $log0Ts = strtotime($candidates[0]['date_time']);
                        $log1Ts = strtotime($candidates[1]['date_time']);

                        // If the two logs are within 60 seconds of each other, it's a bounce/duplicate tap, not a separate In/Out
                        if (($log1Ts - $log0Ts) < 60) {
                            $diffOut = abs($log0Ts - $targetOutTs);
                            $diffIn = abs($log0Ts - $targetInTs);
                            if ($diffOut <= $diffIn && $diffOut <= 12600) {
                                $firstOut = $candidates[0]['date_time'];
                            } elseif ($diffIn <= 12600) {
                                $secondIn = $candidates[0]['date_time'];
                            }
                        } else {
                            $diffOut = abs($log0Ts - $targetOutTs);
                            $diffIn = abs($log1Ts - $targetInTs);

                            if ($diffOut <= 12600) {
                                $firstOut = $candidates[0]['date_time'];
                            }
                            if ($diffIn <= 12600) {
                                $secondIn = $candidates[1]['date_time'];
                            }
                        }
                    } else {
                        $bestOutIdx = -1;
                        $minDiffOut = PHP_INT_MAX;
                        for ($k = 0; $k < count($candidates) - 1; $k++) {
                            $diff = abs(strtotime($candidates[$k]['date_time']) - $targetOutTs);
                            if ($diff <= 12600 && $diff < $minDiffOut) {
                                $minDiffOut = $diff;
                                $bestOutIdx = $k;
                            }
                        }
                        if ($bestOutIdx !== -1) {
                            $firstOut = $candidates[$bestOutIdx]['date_time'];
                        }

                        $startInIdx = ($bestOutIdx !== -1) ? $bestOutIdx + 1 : 0;
                        $bestInIdx = -1;
                        $minDiffIn = PHP_INT_MAX;
                        $outLogTs = ($bestOutIdx !== -1) ? strtotime($candidates[$bestOutIdx]['date_time']) : null;

                        for ($k = $startInIdx; $k < count($candidates); $k++) {
                            $candTs = strtotime($candidates[$k]['date_time']);
                            if ($outLogTs !== null && ($candTs - $outLogTs) < 60) {
                                continue;
                            }
                            $diff = abs($candTs - $targetInTs);
                            if ($diff <= 12600 && $diff < $minDiffIn) {
                                $minDiffIn = $diff;
                                $bestInIdx = $k;
                            }
                        }
                        if ($bestInIdx !== -1) {
                            $secondIn = $candidates[$bestInIdx]['date_time'];
                        }
                    }
                }

                $matched = [
                    'first_in' => $firstIn,
                    'first_out' => $firstOut,
                    'second_in' => $secondIn,
                    'second_out' => $secondOut,
                ];
            } else {
                $firstIn = $firstInTime ? $this->findClosestLog($availableLogs, $date . ' ' . $firstInTime) : null;
                if ($firstIn) { $availableLogs = array_filter($availableLogs, fn($l) => $l['date_time'] !== $firstIn); }

                $firstOut = ($firstOutTime ?: '12:00:00') ? $this->findClosestLog($availableLogs, $date . ' ' . ($firstOutTime ?: '12:00:00'), '00:00:00', '13:00:00') : null;
                if ($firstOut) { $availableLogs = array_filter($availableLogs, fn($l) => $l['date_time'] !== $firstOut); }

                $secondIn = $secondInTime ? $this->findClosestLog($availableLogs, $date . ' ' . $secondInTime) : null;
                if ($secondIn) { $availableLogs = array_filter($availableLogs, fn($l) => $l['date_time'] !== $secondIn); }

                $secondOut = ($secondOutTime && !$isCrossMidnight) ? $this->findClosestLog($availableLogs, $date . ' ' . $secondOutTime) : null;

                $matched = [
                    'first_in' => $firstIn,
                    'first_out' => $firstOut,
                    'second_in' => $secondIn,
                    'second_out' => $secondOut,
                ];
            }
        }

        // Format times to 12-hour format
        return [
            'first_in' => $matched['first_in'] ? $this->formatTime(substr($matched['first_in'], 11, 8)) : null,
            'first_out' => $matched['first_out'] ? $this->formatTime(substr($matched['first_out'], 11, 8)) : null,
            'second_in' => $matched['second_in'] ? $this->formatTime(substr($matched['second_in'], 11, 8)) : null,
            'second_out' => $matched['second_out'] ? $this->formatTime(substr($matched['second_out'], 11, 8)) : null,
        ];
    }

    /**
     * Find the device log closest to a target datetime (within 3 hours 30 mins)
     * Optional time range constraint (e.g., '00:00:00' to '13:00:00')
     */
    private function findClosestLog(array $deviceLogs, string $targetDateTime, ?string $minTime = null, ?string $maxTime = null, int $maxThreshold = 12600): ?string
    {
        $targetTimestamp = strtotime($targetDateTime);
        $closestLog = null;
        $minDiff = PHP_INT_MAX;

        foreach ($deviceLogs as $log) {
            $logTime = substr($log['date_time'], 11, 8);

            if ($minTime !== null && $logTime < $minTime) {
                continue;
            }
            if ($maxTime !== null && $logTime > $maxTime) {
                continue;
            }

            $logTimestamp = strtotime($log['date_time']);
            $diff = abs($logTimestamp - $targetTimestamp);

            if ($diff <= $maxThreshold && $diff < $minDiff) {
                $minDiff = $diff;
                $closestLog = $log['date_time'];
            }
        }

        return $closestLog;
    }

    /**
     * Generate report data with calculated totals
     */
    public function generateReport(int $biometricId, string $dateFrom, string $dateTo): array
    {
        $data = $this->getEmployeeDtrData($biometricId, $dateFrom, $dateTo);

        if (empty($data)) {
            return [];
        }

    // Process daily records with schedule info
        $dailyRecords = [];
        $records = $data['records'];
        $recordCount = count($records);
        $isExternal = ($biometricId >= 8000);
        $employeeProfileId = $isExternal ? null : ($data['employee']['employee_profile_id'] ?? null);

        // Batch-fetch all applications and holidays for the date range
        $applicationsMap = (!$isExternal && $employeeProfileId) ? $this->batchGetApplications($employeeProfileId, $dateFrom, $dateTo) : [];
        $holidaysMap = $this->batchGetHolidays($dateFrom, $dateTo);

        // Fetch employee model for prev-day schedule lookup
        $bioQuery = Biometrics::where('biometric_id', $biometricId);
        if ($isExternal) {
            $employeeModel = $bioQuery->with('externalProfile')->first();
        } else {
            $employeeModel = $bioQuery->with('employeeProfile', 'externalProfile')->first();
        }

        // Batch-fetch ExternalPortal Day Application marks (strictly for external employees)
        $externalApplicationsMap = $isExternal
            ? $this->batchGetExternalApplications($employeeModel, $biometricId, $dateFrom, $dateTo)
            : [];

        for ($i = 0; $i < $recordCount; $i++) {
            $record = $records[$i];
            $deviceLogs = $record['device_logs'];
            $schedule = $record['schedule'];
            $timeShift = $record['time_shift'];

            $date = $record['date'];
            $dateObj = date_create($date);
            $dayNum = (int)$dateObj->format('j');
            $dayName = $dateObj->format('l');
            $dayShort = $dateObj->format('D');

            // Match logs to schedule slots
            $timeSlots = [
                'first_in' => null,
                'first_out' => null,
                'second_in' => null,
                'second_out' => null,
            ];

            $scheduleData = null;
            if ($schedule instanceof \App\Models\ExternalSchedule) {
                $scheduleData = $this->buildExternalScheduleData($schedule);
            } elseif ($schedule && $timeShift) {
                $scheduleData = $this->buildScheduleData($schedule, $timeShift);
            }

            // Handle cross-midnight FIRST: if previous day was cross-midnight, find out time in current day's logs
            $crossMidnightLogDateTime = null;
            $crossMidnightSlot = null;
            $amPmThreshold = '13:00:00';

            // Build previous day's schedule data
            $prevScheduleData = null;
            if ($i > 0) {
                $prevRecord = $records[$i - 1];
                $prevSchedule = $prevRecord['schedule'];
                $prevTimeShift = $prevRecord['time_shift'];

                if ($prevSchedule instanceof \App\Models\ExternalSchedule) {
                    $prevScheduleData = $this->buildExternalScheduleData($prevSchedule);
                } elseif ($prevSchedule && $prevTimeShift) {
                    $prevScheduleData = $this->buildScheduleData($prevSchedule, $prevTimeShift);
                }
            } else {
                // First record: fetch previous day's schedule directly (may be outside dateFrom range)
                $prevDate = date('Y-m-d', strtotime($date . ' -1 day'));
                $prevSchedule = $this->getEmployeeSchedule($biometricId, $prevDate, $employeeModel);

                if ($prevSchedule instanceof \App\Models\ExternalSchedule) {
                    $prevScheduleData = $this->buildExternalScheduleData($prevSchedule);
                } elseif ($prevSchedule) {
                    $prevTimeShift = $prevSchedule->timeShift;
                    if ($prevTimeShift) {
                        $prevScheduleData = $this->buildScheduleData($prevSchedule, $prevTimeShift);
                    }
                }
            }

            if ($prevScheduleData) {

                    if (!empty($prevScheduleData['is_cross_midnight']) && !empty($deviceLogs)) {
                        $prevLastEntry = $prevScheduleData['last_entry'] ?? '08:00:00';
                        $targetDateTime = $date . ' ' . $prevLastEntry;

                        // Dynamic search window based on current day's schedule
                        $maxSearchTime = null;
                        $searchThreshold = 21600; // 6h default when current day has no schedule

                        if ($scheduleData && !empty($scheduleData['first_entry'])) {
                            $prevOutTs = strtotime($date . ' ' . $prevLastEntry);
                            $currInTs = strtotime($date . ' ' . $scheduleData['first_entry']);

                            if ($currInTs > $prevOutTs) {
                                // Only claim logs strictly closer to yesterday's checkout than to today's first_entry
                                // so early arrivals for today's shift are never stolen as cross-midnight checkouts.
                                $midTs = (int) floor(($prevOutTs + $currInTs) / 2);
                                $maxSearchTime = date('H:i:s', max($prevOutTs, $midTs - 1));
                                $searchThreshold = 12600; // 3.5h standard schedule window
                            } else {
                                // Overlapping/back-to-back shift (e.g. 24h 08:00->08:00 followed by 08:00->17:00)
                                $maxSearchTime = $scheduleData['first_entry'];
                                $searchThreshold = 3600;
                            }
                        }

                        $crossMidnightLogDateTime = $this->findClosestLog($deviceLogs, $targetDateTime, '00:00:00', $maxSearchTime, $searchThreshold);

                        // Dynamic AM/PM threshold from current day's schedule
                        if ($scheduleData) {
                            if (!empty($scheduleData['second_entry'])) {
                                $amPmThreshold = $scheduleData['second_entry'];
                            } elseif (!empty($scheduleData['first_entry'])
                                && !empty($scheduleData['last_entry'])
                                && $scheduleData['first_entry'] !== $scheduleData['last_entry']) {
                                $firstTs = strtotime($scheduleData['first_entry']);
                                $lastTs = strtotime($scheduleData['last_entry']);
                                $midTs = (int)(($firstTs + $lastTs) / 2);
                                $amPmThreshold = date('H:i:s', $midTs);
                            }
                        }

                        if ($crossMidnightLogDateTime) {
                            $logTime = substr($crossMidnightLogDateTime, 11, 8);
                            $formattedTime = $this->formatTime($logTime);

                            // AM log -> first_out; PM log -> second_out
                            if ($logTime < $amPmThreshold) {
                                $timeSlots['first_out'] = $formattedTime;
                                $crossMidnightSlot = 'first_out';
                            } else {
                                $timeSlots['second_out'] = $formattedTime;
                                $crossMidnightSlot = 'second_out';
                            }
                        }
                    }
                }

            // Remove cross-midnight log from device logs so it's not reused by matchLogsToScheduleSlots
            $logsForMatching = $deviceLogs;
            $isPrevCrossMidnight = !empty($prevScheduleData['is_cross_midnight']);
            $currentAmPmThreshold = $amPmThreshold ?? '13:00:00';
            if ($crossMidnightLogDateTime !== null) {
                $crossMidnightTs = strtotime($crossMidnightLogDateTime);
                $logsForMatching = array_values(array_filter($deviceLogs, function ($log) use ($crossMidnightLogDateTime, $crossMidnightTs, $scheduleData, $currentAmPmThreshold) {
                    if ($log['date_time'] === $crossMidnightLogDateTime) {
                        return false;
                    }
                    // If no schedule on current day, all morning logs before $currentAmPmThreshold belong to the cross-midnight shift checkout
                    if (!$scheduleData && substr($log['date_time'], 11, 8) < $currentAmPmThreshold) {
                        return false;
                    }
                    // Ignore duplicate/bounce taps within 60 seconds of the cross-midnight punch
                    if (abs(strtotime($log['date_time']) - $crossMidnightTs) < 60) {
                        return false;
                    }
                    return true;
                }));
            } elseif ($isPrevCrossMidnight && !$scheduleData) {
                // Previous day was cross-midnight, current day has no schedule: morning logs belong to prev night checkout
                $logsForMatching = array_values(array_filter($deviceLogs, function ($log) use ($currentAmPmThreshold) {
                    return substr($log['date_time'], 11, 8) >= $currentAmPmThreshold;
                }));
            }

            if (!empty($logsForMatching) && $scheduleData) {
                $matchedSlots = $this->matchLogsToScheduleSlots($logsForMatching, $scheduleData, $date);
                $hasScheduledBreak = !empty($scheduleData['second_entry']) && !empty($scheduleData['third_entry']);

                // Merge: preserve cross-midnight checkout unless today's own scheduled break slot matched a log
                foreach ($matchedSlots as $key => $value) {
                    if ($value !== null && ($timeSlots[$key] === null || ($hasScheduledBreak && $key === $crossMidnightSlot))) {
                        $timeSlots[$key] = $value;
                        if ($key === $crossMidnightSlot) {
                            $crossMidnightSlot = null;
                        }
                    }
                }
            }

            // If no schedule but has device logs, create regulated entries using 12 PM split
            $regulatedEntries = null;
            if (!$scheduleData && !empty($logsForMatching)) {
                $amLogs = [];
                $pmLogs = [];
                foreach ($logsForMatching as $log) {
                    $logTime = substr($log['date_time'], 11, 8);
                    $formattedTime = $this->formatTime($logTime);
                    if ($logTime < '12:00:00') {
                        $amLogs[] = $formattedTime;
                    } else {
                        $pmLogs[] = $formattedTime;
                    }
                }
                sort($amLogs);
                sort($pmLogs);
                $regulatedEntries = [
                    'first_in' => count($amLogs) >= 1 ? $amLogs[0] : null,
                    'first_out' => count($amLogs) >= 2 ? $amLogs[1] : null,
                    'second_in' => count($pmLogs) >= 1 ? $pmLogs[0] : null,
                    'second_out' => count($pmLogs) >= 2 ? $pmLogs[1] : null,
                ];
            }

            // Format schedule
            $hasSchedule = [];
            if ($scheduleData) {
                $hasSchedule[] = $scheduleData;
            }

            // Fetch applications (internal employees only)
            $applications = $applicationsMap[$date] ?? [
                'has_leave' => [],
                'has_ob' => [],
                'has_ot' => [],
                'has_cto' => [],
                'has_ta' => null,
            ];

            // Fetch holiday
            $holiday = $holidaysMap[$date] ?? null;

            // Attendance status logic
            $isWeekend = $dayName === 'Saturday' || $dayName === 'Sunday';
            $isFuture = $date > date('Y-m-d');
            $hasEntries = $timeSlots['first_in'] !== null || $timeSlots['first_out'] !== null || $timeSlots['second_in'] !== null || $timeSlots['second_out'] !== null;
            $hasOwnEntries = !empty($logsForMatching);
            $hasScheduleData = $scheduleData !== null;
            $remarks = null;

            $appliedExternalApp = null;

            // TA: if approved time adjustment exists, override time slots with TA values
            if ($applications['has_ta']) {
                $ta = $applications['has_ta'];
                if (!empty($ta['first_in'])) {
                    $timeSlots['first_in'] = $this->formatTime($ta['first_in']);
                }
                if (!empty($ta['first_out'])) {
                    $timeSlots['first_out'] = $this->formatTime($ta['first_out']);
                }
                if (!empty($ta['second_in'])) {
                    $timeSlots['second_in'] = $this->formatTime($ta['second_in']);
                }
                if (!empty($ta['second_out'])) {
                    $timeSlots['second_out'] = $this->formatTime($ta['second_out']);
                }
            } elseif ($hasEntries && $hasScheduleData) {
                // Has schedule and matched logs — display actual time entries (both internal & external)
            } elseif (!empty($applications['has_leave'])) {
                $leave = $applications['has_leave'][0];
                $leaveType = $leave['leavetype'] ?? '';
                $leaveReason = $leave['reason'] ?? '';
                $timeSlots['first_in'] = 'LV';
                $timeSlots['first_out'] = null;
                $timeSlots['second_in'] = null;
                $timeSlots['second_out'] = null;
                $remarks = 'Leave' . ($leaveType ? " ({$leaveType})" : '') . ($leaveReason ? " - {$leaveReason}" : '');
            } elseif (!empty($applications['has_ob'])) {
                $timeSlots['first_in'] = 'OB';
                $timeSlots['first_out'] = null;
                $timeSlots['second_in'] = null;
                $timeSlots['second_out'] = null;
                $remarks = 'Official Business';
            } elseif (!empty($applications['has_ot'])) {
                $timeSlots['first_in'] = 'OT';
                $timeSlots['first_out'] = null;
                $timeSlots['second_in'] = null;
                $timeSlots['second_out'] = null;
                $remarks = 'Official Time';
            } elseif (!empty($applications['has_cto'])) {
                $timeSlots['first_in'] = 'CTO';
                $timeSlots['first_out'] = null;
                $timeSlots['second_in'] = null;
                $timeSlots['second_out'] = null;
                $remarks = 'CTO';
            } else {
                $externalApplication = $isExternal ? ($externalApplicationsMap[$date] ?? null) : null;

                if (!empty($externalApplication)) {
                    // ExternalPortal Day Application:
                    // - No schedule (even if device logs exist) -> display application over logs
                    // - Has schedule with no matched logs -> display application instead of ABSENT
                    $appliedExternalApp = $externalApplication;
                    $timeSlots['first_in'] = $externalApplication['print_label'];
                    $timeSlots['first_out'] = null;
                    $timeSlots['second_in'] = null;
                    $timeSlots['second_out'] = null;
                    $remarks = $externalApplication['print_label'];
                } elseif ($hasScheduleData && !$hasEntries && !$isFuture) {
                    $timeSlots['first_in'] = 'ABSENT';
                } elseif (!$hasScheduleData && $holiday) {
                    if ($hasEntries) {
                        $timeSlots['second_in'] = $holiday['description'];
                        $remarks = $holiday['description'];
                    } else {
                        $timeSlots['first_in'] = $holiday['description'];
                        $timeSlots['first_out'] = null;
                        $timeSlots['second_in'] = null;
                        $timeSlots['second_out'] = null;
                        $remarks = $holiday['description'];
                    }
                } elseif (!$hasScheduleData && !empty($prevScheduleData['is_cross_midnight'])) {
                    $timeSlots['first_in'] = 'DAY OFF';
                    $remarks = null;
                } elseif (!$hasScheduleData && $hasOwnEntries) {
                    $timeSlots['first_in'] = null;
                    $remarks = 'no schedule';
                } elseif (!$hasScheduleData && !$hasOwnEntries && $isWeekend) {
                    $timeSlots['first_in'] = 'DAY OFF';
                } elseif (!$hasScheduleData && !$hasOwnEntries && !$isWeekend && !$isFuture) {
                    $timeSlots['first_in'] = 'DAY OFF';
                } elseif ($isFuture && $isWeekend) {
                    $timeSlots['first_in'] = 'DAY OFF';
                } elseif ($isFuture && !$isWeekend) {
                    $timeSlots['first_in'] = null;
                }
            }

            // Calculate undertime (skip for future dates)
            if ($isFuture) {
                $undertime = 0;
            } else {
                $undertime = $this->calculateUndertime($timeSlots, $scheduleData, $crossMidnightSlot);
            }

            $dailyRecords[] = [
                'dtr_date' => $date,
                'day' => $dayNum,
                'day_name' => $dayName,
                'day_short' => $dayShort,
                'first_in' => $timeSlots['first_in'],
                'first_out' => $timeSlots['first_out'],
                'second_in' => $timeSlots['second_in'],
                'second_out' => $timeSlots['second_out'],
                'has_leave' => $applications['has_leave'],
                'has_ob' => $applications['has_ob'],
                'has_ot' => $applications['has_ot'],
                'has_cto' => $applications['has_cto'],
                'has_ta' => $applications['has_ta'],
                'external_application' => $appliedExternalApp,
                'has_schedule' => $hasSchedule,
                'has_undertime' => [],
                'has_holiday' => $holiday ? [$holiday] : [],
                'undertime' => $undertime,
                'undertime_in_words' => $this->minutesToWords($undertime),
                'attendance_status' => 1,
                'remarks' => $remarks,
                'regulated_entries' => $regulatedEntries ?? null,
                'data'=>$deviceLogs
            ];
        }

        //dd("test",$dailyRecords[2],$dailyRecords[3]);
      //dd("test",$dailyRecords);

        // Calculate totals
        $totalDays = count($dailyRecords);

        return [
            'employee' => $data['employee'],
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'arrival_departure' => $this->buildArrivalDeparture($dailyRecords),
            'hours' => $this->buildScheduleHours($dailyRecords),
            'daily_records' => $dailyRecords,
            'summary' => [
                'total_days' => $totalDays,
            ],
        ];
    }

    /**
     * Format a time string (H:i:s) to compact AM/PM format (e.g., 8AM, 1PM)
     */
    private function formatTimeForArrival(?string $time): ?string
    {
        if (!$time) {
            return null;
        }
        $timestamp = strtotime($time);
        if ($timestamp === false) {
            return null;
        }
        return date('gA', $timestamp);
    }

    /**
     * Build arrival/departure string from unique schedules across all daily records
     */
    private function buildArrivalDeparture(array $dailyRecords): ?string
    {
        $uniqueSchedules = [];
        $seen = [];

        foreach ($dailyRecords as $record) {
            if (empty($record['has_schedule'])) {
                continue;
            }
            foreach ($record['has_schedule'] as $schedule) {
                $first = $schedule['first_entry'] ?? null;
                $second = $schedule['second_entry'] ?? null;
                $third = $schedule['third_entry'] ?? null;
                $last = $schedule['last_entry'] ?? null;

                $key = "{$first}/{$second}/{$third}/{$last}";
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $parts = [];
                if ($first && $second) {
                    $parts[] = $this->formatTimeForArrival($first) . '/' . $this->formatTimeForArrival($second);
                }
                if ($third && $last) {
                    $parts[] = $this->formatTimeForArrival($third) . '/' . $this->formatTimeForArrival($last);
                }
                if (empty($parts) && $first && $last) {
                    $parts[] = $this->formatTimeForArrival($first) . '/' . $this->formatTimeForArrival($last);
                }

                if (!empty($parts)) {
                    $uniqueSchedules[] = implode(' ', $parts);
                }
            }
        }

        if (empty($uniqueSchedules)) {
            return null;
        }

        return implode(' | ', $uniqueSchedules);
    }

    /**
     * Build schedule hours string from unique schedules across all daily records
     */
    private function buildScheduleHours(array $dailyRecords): ?string
    {
        $uniqueHours = [];
        $seen = [];

        foreach ($dailyRecords as $record) {
            if (empty($record['has_schedule'])) {
                continue;
            }
            foreach ($record['has_schedule'] as $schedule) {
                $first = $schedule['first_entry'] ?? null;
                $second = $schedule['second_entry'] ?? null;
                $third = $schedule['third_entry'] ?? null;
                $last = $schedule['last_entry'] ?? null;
                $isCrossMidnight = $schedule['is_cross_midnight'] ?? false;

                // 24h pattern: first_in === first_out
                if ($first !== null && $last !== null && $first === $last && !$second && !$third) {
                    $hours = 24;
                } elseif ($first && $second && $third && $last) {
                    // Split shift: (second - first) + (last - third)
                    $hours = $this->calculateHourDiff($first, $second) + $this->calculateHourDiff($third, $last);
                } elseif ($first && $last) {
                    // Single pair
                    if ($isCrossMidnight || $first > $last) {
                        // Cross-midnight: (24 - first) + last
                        $hours = $this->calculateHourDiff($first, '24:00:00') + $this->calculateHourDiff('00:00:00', $last);
                    } else {
                        $hours = $this->calculateHourDiff($first, $last);
                    }
                } else {
                    continue;
                }

                $hours = (int) round($hours);
                if (isset($seen[$hours])) {
                    continue;
                }
                $seen[$hours] = true;
                $uniqueHours[] = "{$hours} Hours";
            }
        }

        if (empty($uniqueHours)) {
            return null;
        }

        return implode(' | ', $uniqueHours);
    }

    /**
     * Calculate hour difference between two time strings
     */
    private function calculateHourDiff(string $from, string $to): float
    {
        $fromTs = strtotime($from);
        $toTs = strtotime($to);
        return ($toTs - $fromTs) / 3600;
    }

    /**
     * Calculate undertime in minutes by comparing actual log times vs schedule times
     */
    private function calculateUndertime(array $timeSlots, ?array $scheduleData, ?string $crossMidnightSlot = null): ?int
    {
        if (!$scheduleData) {
            return null;
        }

        $first = $scheduleData['first_entry'] ?? null;
        $second = $scheduleData['second_entry'] ?? null;
        $third = $scheduleData['third_entry'] ?? null;
        $last = $scheduleData['last_entry'] ?? null;

        if (!$first) {
            return null;
        }

        $totalMinutes = 0;

        // Convert time slots from 'h:i A' format to minutes since midnight
        $toMinutes = function (?string $time): ?int {
            if (!$time) {
                return null;
            }
            $ts = strtotime($time);
            if ($ts === false) {
                return null;
            }
            return (int)date('H', $ts) * 60 + (int)date('i', $ts);
        };

        // Convert schedule time from 'H:i:s' format to minutes since midnight
        $toMinutesFrom24 = function (?string $time): ?int {
            if (!$time) {
                return null;
            }
            $parts = explode(':', $time);
            return (int)$parts[0] * 60 + (int)$parts[1];
        };

        $schedFirst = $toMinutesFrom24($first);
        $schedSecond = $toMinutesFrom24($second);
        $schedThird = $toMinutesFrom24($third);
        $schedLast = $toMinutesFrom24($last);

        $actualFirstIn = $toMinutes($timeSlots['first_in']);
        $actualFirstOut = $crossMidnightSlot === 'first_out' ? null : $toMinutes($timeSlots['first_out']);
        $actualSecondIn = $toMinutes($timeSlots['second_in']);
        $actualSecondOut = $crossMidnightSlot === 'second_out' ? null : $toMinutes($timeSlots['second_out']);

        // Skip undertime calculation for non-time values (LV, OB, OT, CTO, ABSENT, DAY OFF, holidays)
        $isNonTimeValue = function ($val) use ($toMinutes) {
            return $val !== null && $toMinutes($val) === null;
        };
        if ($isNonTimeValue($timeSlots['first_in']) || $isNonTimeValue($timeSlots['first_out'])) {
            return null;
        }

        if ($second && $third) {
            // Split shift (e.g., 8AM-12PM / 1PM-5PM)
            // AM shift: first_in → first_out vs schedFirst → schedSecond
            if ($actualFirstIn === null && $actualFirstOut === null) {
                // Both AM punches missing → entire AM shift is undertime
                $totalMinutes += $schedSecond - $schedFirst;
            } elseif ($actualFirstIn === null) {
                // Missing first_in → count full AM shift as undertime
                $totalMinutes += $schedSecond - $schedFirst;
            } else {
                // Late arrival
                if ($actualFirstIn > $schedFirst) {
                    $totalMinutes += $actualFirstIn - $schedFirst;
                }
                // Early out (AM)
                if ($actualFirstOut !== null && $actualFirstOut < $schedSecond) {
                    $totalMinutes += $schedSecond - $actualFirstOut;
                }
            }

            // PM shift: second_in → second_out vs schedThird → schedLast
            if ($actualSecondIn === null && $actualSecondOut === null) {
                // Both PM punches missing → entire PM shift is undertime
                $totalMinutes += $schedLast - $schedThird;
            } elseif ($actualSecondIn === null) {
                // Missing second_in → count full PM shift as undertime
                $totalMinutes += $schedLast - $schedThird;
            } else {
                // Late in (PM)
                if ($actualSecondIn > $schedThird) {
                    $totalMinutes += $actualSecondIn - $schedThird;
                }
                // Early out (PM)
                if ($actualSecondOut !== null && $actualSecondOut < $schedLast) {
                    $totalMinutes += $schedLast - $actualSecondOut;
                }
            }
        } else {
            // Single pair schedule (e.g., 8AM-4PM, 2PM-10PM, 10PM-6AM)
            $schedLastTime = $schedLast ?? $schedSecond;
            $actualIn = $actualFirstIn ?? $actualSecondIn;
            $actualOut = $actualSecondOut ?? $actualFirstOut;

            // Late arrival
            if ($actualIn !== null && $schedFirst !== null && $actualIn > $schedFirst) {
                $totalMinutes += $actualIn - $schedFirst;
            }

            // Early departure (undertime)
            if ($actualOut !== null && $schedLastTime !== null) {
                $isCrossMidnight = ($schedLastTime < $schedFirst);
                $effSchedLast = $isCrossMidnight ? ($schedLastTime + 24 * 60) : $schedLastTime;
                $effActualOut = ($isCrossMidnight && $actualOut < $schedFirst) ? ($actualOut + 24 * 60) : $actualOut;

                if ($effActualOut < $effSchedLast) {
                    $totalMinutes += $effSchedLast - $effActualOut;
                }
            }
        }

        return $totalMinutes > 0 ? $totalMinutes : null;
    }

    /**
     * Convert minutes to human-readable words (e.g., '1 hour 30 minutes')
     */
    private function minutesToWords(?int $minutes): ?string
    {
        if (!$minutes || $minutes <= 0) {
            return null;
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours . ' hour' . ($hours > 1 ? 's' : '');
        }
        if ($mins > 0) {
            $parts[] = $mins . ' minute' . ($mins > 1 ? 's' : '');
        }

        return implode(' ', $parts);
    }

    /**
     * Filter device logs into time slots using interval-based logic.
     * Pattern: first_in → 3.5hr gap → first_out → 2min gap → second_in → 3hr gap → second_out
     */
    private function filterByIntervals(array $deviceLogs): array
    {
        $slots = [
            'first_in' => null,
            'first_out' => null,
            'second_in' => null,
            'second_out' => null,
        ];

        if (empty($deviceLogs)) {
            return $slots;
        }

        // Sort logs by date_time ascending
        usort($deviceLogs, fn($a, $b) => strcmp($a['date_time'], $b['date_time']));

        $usedIndices = [];

        // Entry 1: first_in = first log of the day
        $slots['first_in'] = $this->formatTime(substr($deviceLogs[0]['date_time'], 11, 8));
        $usedIndices[] = 0;

        // Entry 2: first_out = first log >= 3 hours 30 mins after first_in
        $firstInTime = strtotime($deviceLogs[0]['date_time']);
        for ($i = 1; $i < count($deviceLogs); $i++) {
            if (in_array($i, $usedIndices)) {
                continue;
            }
            $logTime = strtotime($deviceLogs[$i]['date_time']);
            if (($logTime - $firstInTime) >= 12600) {
                $slots['first_out'] = $this->formatTime(substr($deviceLogs[$i]['date_time'], 11, 8));
                $usedIndices[] = $i;
                $firstOutTime = $logTime;
                break;
            }
        }

        if (!isset($firstOutTime)) {
            return $slots;
        }

        // Entry 3: second_in = first log >= 1 minute after first_out
        for ($i = 1; $i < count($deviceLogs); $i++) {
            if (in_array($i, $usedIndices)) {
                continue;
            }
            $logTime = strtotime($deviceLogs[$i]['date_time']);
            if (($logTime - $firstOutTime) >= 60) {
                $slots['second_in'] = $this->formatTime(substr($deviceLogs[$i]['date_time'], 11, 8));
                $usedIndices[] = $i;
                $secondInTime = $logTime;
                break;
            }
        }

        if (!isset($secondInTime)) {
            return $slots;
        }

        // Entry 4: second_out = first log >= 2 hours after second_in
        for ($i = 1; $i < count($deviceLogs); $i++) {
            if (in_array($i, $usedIndices)) {
                continue;
            }
            $logTime = strtotime($deviceLogs[$i]['date_time']);
            if (($logTime - $secondInTime) >= 7200) {
                $slots['second_out'] = $this->formatTime(substr($deviceLogs[$i]['date_time'], 11, 8));
                $usedIndices[] = $i;
                break;
            }
        }

        return $slots;
    }

    /**
     * Get self-service DTR for a single day
     */
    public function getSelfDtr(int $biometricId, string $date): array
    {
        $isExternal = ($biometricId >= 8000);

        if ($isExternal) {
            $employee = Biometrics::where('biometric_id', $biometricId)
                ->with('externalProfile')
                ->first();
            $hasInternal = false;
        } else {
            $employee = Biometrics::where('biometric_id', $biometricId)
                ->with('employeeProfile', 'externalProfile')
                ->first();
            $hasInternal = \App\Models\EmployeeProfile::where('biometric_id', $biometricId)
                ->whereNull('deleted_at')
                ->exists();
        }

        $hasExternal = \App\Models\ExternalEmployee::where('biometric_id', $biometricId)->exists();

        if (!$employee && !$hasInternal && !$hasExternal) {
            return [];
        }

        $stdLogs = DeviceLogs::where('biometric_id', $biometricId)->get();

        $hrbLogs = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('device_logs_hrbliz')) {
            $hrbLogs = DeviceLogsHrbliz::where('biometric_id', $biometricId)->get();
        }

        $allLogs = $stdLogs->concat($hrbLogs)
            ->sortBy('date_time')
            ->values()
            ->toArray();

        $dateLogs = array_values(array_filter($allLogs, fn($log) => $log['dtr_date'] === $date));

        $schedule = $this->getEmployeeSchedule($biometricId, $date, $employee);
        $timeShift = ($schedule && !($schedule instanceof \App\Models\ExternalSchedule)) ? $schedule->timeShift : null;

        $scheduleData = null;
        if ($schedule instanceof \App\Models\ExternalSchedule) {
            $scheduleData = $this->buildExternalScheduleData($schedule);
        } elseif ($schedule && $timeShift) {
            $scheduleData = $this->buildScheduleData($schedule, $timeShift);
        }

        // Schedule-based matching takes priority when schedule is present
        if (!empty($dateLogs) && $scheduleData) {
            $timeSlots = $this->matchLogsToScheduleSlots($dateLogs, $scheduleData, $date);
            // Fallback: interval-based matching fills remaining null slots if needed
            $intervalSlots = $this->filterByIntervals($dateLogs);
            foreach ($intervalSlots as $key => $value) {
                if ($timeSlots[$key] === null && $value !== null) {
                    $timeSlots[$key] = $value;
                }
            }
        } else {
            // Interval-based matching when no schedule
            $timeSlots = $this->filterByIntervals($dateLogs);
        }

        // Format: lowercase am/pm, ' --:--' for nulls
        $formatSlot = fn($val) => $val !== null ? strtolower($val) : ' --:--';

        return [
            'dtr_date' => $date,
            'first_in' => $formatSlot($timeSlots['first_in']),
            'first_out' => $formatSlot($timeSlots['first_out']),
            'second_in' => $formatSlot($timeSlots['second_in']),
            'second_out' => $formatSlot($timeSlots['second_out']),
            'schedule' => $scheduleData ?? (object) [],
            'deviceLogs' => [
                'dtr_date' => count($dateLogs) > 0,
                'logs' => $allLogs,
            ],
        ];
    }
}
