<?php

namespace App\Console\Commands;

use App\Models\Biometrics;
use App\Models\DeviceLogs;
use App\Models\DeviceLogsHrbliz;
use App\Models\Devices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FixUnknownHrblizLogs extends Command
{
    protected $signature = 'logs:fix-hrbliz-unknown
        {--date= : Only fix logs on a specific dtr_date (YYYY-MM-DD)}
        {--from= : Start dtr_date filter (YYYY-MM-DD)}
        {--to= : End dtr_date filter (YYYY-MM-DD)}
        {--table=all : Target table: all, hrbliz, or standard}
        {--dry-run : Preview changes without modifying the database}';

    protected $description = 'Backfill Unknown or raw HRBLIZ biometric IDs in device_logs_hrbliz and device_logs using the biometrics mapping table';

    public function handle(): int
    {
        if (!Schema::hasTable('biometrics')) {
            $this->error('biometrics table does not exist.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $date = $this->option('date');
        $from = $this->option('from');
        $to = $this->option('to');
        $tableOpt = strtolower((string) ($this->option('table') ?: 'all'));

        if (!in_array($tableOpt, ['all', 'hrbliz', 'standard'], true)) {
            $this->error('Invalid --table option. Use all, hrbliz, or standard.');
            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('DRY RUN MODE: No database records will be modified.');
        }

        // 1. Load all biometrics mappings into memory for fast lookup
        $relations = [];
        if (Schema::hasTable('employee_profiles') && Schema::hasTable('personal_informations')) {
            $relations[] = 'employeeProfile.personalInformation';
        }
        if (Schema::hasTable('external_employees')) {
            $relations[] = 'externalProfile';
        }

        $bioQuery = Biometrics::query();
        if (!empty($relations)) {
            $bioQuery->with($relations);
        }

        $byHrbliz = [];
        $byCanonical = [];

        foreach ($bioQuery->cursor() as $bio) {
            $resolvedName = $this->resolveBiometricName($bio);
            $entry = [
                'biometric_id' => (string) $bio->biometric_id,
                'hrbliz_biometric_id' => $bio->hrbliz_biometric_id ? (string) $bio->hrbliz_biometric_id : null,
                'name' => $resolvedName,
            ];

            if (!empty($bio->biometric_id)) {
                $byCanonical[(int) $bio->biometric_id] = $entry;
            }
            if (!empty($bio->hrbliz_biometric_id)) {
                $byHrbliz[(int) $bio->hrbliz_biometric_id] = $entry;
            }
        }

        $hrblizDeviceNames = [];
        if (Schema::hasTable('devices') && Schema::hasColumn('devices', 'is_hrbliz')) {
            $hrblizDeviceNames = Devices::where('is_hrbliz', 1)
                ->whereNotNull('device_name')
                ->pluck('device_name')
                ->all();
        }

        $summary = [
            'scanned' => 0,
            'updated' => 0,
            'duplicates_removed' => 0,
            'unmatched' => 0,
        ];

        // 2. Process device_logs_hrbliz
        if (in_array($tableOpt, ['all', 'hrbliz'], true) && Schema::hasTable('device_logs_hrbliz')) {
            $this->info('Scanning device_logs_hrbliz...');
            $this->processTable(
                DeviceLogsHrbliz::class,
                true,
                $byHrbliz,
                $byCanonical,
                $hrblizDeviceNames,
                $date,
                $from,
                $to,
                $dryRun,
                $summary
            );
        }

        // 3. Process device_logs (HRBLIZ devices or Unknown names)
        if (in_array($tableOpt, ['all', 'standard'], true) && Schema::hasTable('device_logs')) {
            $this->info('Scanning device_logs...');
            $this->processTable(
                DeviceLogs::class,
                false,
                $byHrbliz,
                $byCanonical,
                $hrblizDeviceNames,
                $date,
                $from,
                $to,
                $dryRun,
                $summary
            );
        }

        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            [
                ['Scanned candidate rows', $summary['scanned']],
                [$dryRun ? 'Would update' : 'Updated', $summary['updated']],
                [$dryRun ? 'Would remove duplicates' : 'Duplicates removed', $summary['duplicates_removed']],
                ['Still unmatched', $summary['unmatched']],
            ]
        );

        return self::SUCCESS;
    }

    private function processTable(
        string $modelClass,
        bool $isHrblizTable,
        array $byHrbliz,
        array $byCanonical,
        array $hrblizDeviceNames,
        ?string $date,
        ?string $from,
        ?string $to,
        bool $dryRun,
        array &$summary
    ): void {
        $query = $modelClass::query();

        if ($date) {
            $query->where('dtr_date', $date);
        } else {
            if ($from) {
                $query->where('dtr_date', '>=', $from);
            }
            if ($to) {
                $query->where('dtr_date', '<=', $to);
            }
        }

        // Only scan rows with Unknown or empty names to avoid touching already-resolved canonical logs
        $query->where(function ($q) {
            $q->whereNull('name')
                ->orWhere('name', '')
                ->orWhereRaw('LOWER(TRIM(name)) = ?', ['unknown']);
        });

        $query->orderBy('id')->chunkById(500, function ($rows) use (
            $modelClass,
            $isHrblizTable,
            $byHrbliz,
            $byCanonical,
            $hrblizDeviceNames,
            $dryRun,
            &$summary
        ) {
            foreach ($rows as $row) {
                $rawPin = trim((string) $row->biometric_id);
                if (!is_numeric($rawPin) || (int) $rawPin <= 0) {
                    continue;
                }

                $intPin = (int) $rawPin;
                $currentName = trim((string) ($row->name ?? ''));
                $isUnknownName = ($currentName === '' || strtolower($currentName) === 'unknown');
                $isHrblizRow = $isHrblizTable
                    || (!empty($row->device_name) && str_contains(strtoupper((string) $row->device_name), 'HRBLIZ'))
                    || (!empty($row->device_name) && in_array($row->device_name, $hrblizDeviceNames, true));

                $matched = null;
                if ($isHrblizRow) {
                    if (isset($byHrbliz[$intPin])) {
                        $matched = $byHrbliz[$intPin];
                    } elseif ($isUnknownName && isset($byCanonical[$intPin])) {
                        $matched = $byCanonical[$intPin];
                    }
                } else {
                    if ($isUnknownName && isset($byCanonical[$intPin])) {
                        $matched = $byCanonical[$intPin];
                    }
                }

                if (!$matched) {
                    if ($isUnknownName) {
                        $summary['scanned']++;
                        $summary['unmatched']++;
                    }
                    continue;
                }

                $newBioId = $matched['biometric_id'];
                $newName = $isUnknownName
                    ? ($matched['name'] ?: $currentName)
                    : $currentName;

                $bioChanged = ((string) $row->biometric_id !== $newBioId);
                $nameChanged = ($newName !== '' && $newName !== $currentName);

                if (!$bioChanged && !$nameChanged) {
                    continue;
                }

                $summary['scanned']++;

                // Check for duplicate if biometric_id is changing to canonical ID
                if ($bioChanged) {
                    $duplicateExists = $modelClass::where('biometric_id', $newBioId)
                        ->where('date_time', $row->date_time)
                        ->where('id', '!=', $row->id)
                        ->exists();

                    if ($duplicateExists) {
                        $summary['duplicates_removed']++;
                        if (!$dryRun) {
                            $row->delete();
                        }
                        continue;
                    }
                }

                $summary['updated']++;
                if (!$dryRun) {
                    $row->biometric_id = $newBioId;
                    if ($nameChanged) {
                        $row->name = $newName;
                    }
                    $row->save();
                }
            }
        });
    }

    private function resolveBiometricName(Biometrics $bio): ?string
    {
        if ($bio->relationLoaded('employeeProfile') && $bio->employeeProfile && $bio->employeeProfile->personalInformation) {
            $pi = $bio->employeeProfile->personalInformation;
            $fullName = trim(($pi->first_name ?? '') . ' ' . ($pi->last_name ?? ''));
            if ($fullName !== '') {
                return $fullName;
            }
        }

        if ($bio->relationLoaded('externalProfile') && $bio->externalProfile) {
            $extName = trim(($bio->externalProfile->first_name ?? '') . ' ' . ($bio->externalProfile->last_name ?? ''));
            if ($extName !== '') {
                return $extName;
            }
        }

        if (!empty($bio->name) && strtolower(trim((string) $bio->name)) !== 'unknown') {
            return trim((string) $bio->name);
        }

        return null;
    }
}
