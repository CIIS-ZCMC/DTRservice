<?php

namespace App\Console\Commands;

use App\Models\Biometrics;
use App\Models\Devices;
use App\Services\BiometricSyncService;
use App\Services\DeviceCommandService;
use App\Services\RegistrationLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SyncMissingBiometricsToDevice extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'biometrics:sync-missing
                            {device_sn? : Target device serial number}
                            {--pin= : Specific biometric ID(s) / PIN(s) to check and sync (comma-separated for multiple, e.g. 2752,1437)}
                            {--all-devices : Inspect and sync missing data to all active sync-receiving devices}
                            {--dry-run : Preview missing/mismatched data without queueing any commands}
                            {--no-clean : Skip deleting ghost/extra finger slots on synced users}
                            {--table : Display detailed per-PIN breakdown table in console}
                            {--timeout=5 : SOAP connection timeout per device in seconds}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Inspect live device memory via TAD/SOAP and push only missing users, missing/outdated templates, profile fixes, and ghost slot cleanups from the central database';

    public function __construct(
        protected BiometricSyncService $syncService,
        protected DeviceCommandService $commandService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        @ini_set('memory_limit', '2048M');
        DB::disableQueryLog();

        $deviceSn = $this->argument('device_sn');
        $pinOption = $this->option('pin');
        $allDevices = (bool)$this->option('all-devices');
        $dryRun = (bool)$this->option('dry-run');
        $cleanGhosts = !(bool)$this->option('no-clean');
        $showTable = (bool)$this->option('table') || $dryRun || !empty($pinOption);
        $timeout = max(1, min(30, (int)$this->option('timeout')));

        if (!$deviceSn && !$allDevices) {
            $this->error('Please specify a target device serial number or use --all-devices.');
            return 1;
        }

        // 1. Resolve target devices
        $devices = $this->resolveTargetDevices($deviceSn, $allDevices);
        if ($devices === null) {
            return 1;
        }
        if ($devices->isEmpty()) {
            $this->warn('No active sync-receiving target devices found.');
            return 0;
        }

        // 2. Parse optional PIN filter
        $filterPins = [];
        if ($pinOption !== null && trim((string)$pinOption) !== '') {
            $filterPins = array_values(array_unique(array_filter(
                array_map('trim', explode(',', (string)$pinOption)),
                fn($v) => $v !== '' && ctype_digit($v) && (int)$v > 0
            )));
        }

        // 3. Query central DB masterlist
        $users = $this->fetchDbUsers($filterPins);
        $totalUsers = $users->count();
        $totalDevices = $devices->count();

        if ($dryRun) {
            $this->warn('DRY-RUN MODE: Inspecting live device(s) and calculating diffs only. No commands will be queued.');
        }

        $this->info("Checking {$totalUsers} DB user(s) against {$totalDevices} device(s)...");

        if ($totalUsers === 0) {
            $this->warn('No enrolled users found in the central biometrics table matching the criteria.');
            return 0;
        }

        $deviceSummaryRows = [];
        $detailRows = [];
        $totalCommandsQueued = 0;
        $totalDevicesSkippedOffline = 0;
        $totalDevicesInspected = 0;

        // Partition devices with valid IPs and fetch all live snapshots concurrently via curl_multi
        $validDevices = [];
        $deviceFilterPinsBySn = [];
        foreach ($devices as $device) {
            $sn = (string)$device->serial_number;
            $ip = (string)($device->ip_address ?? '');

            if ($ip === '' || $ip === '0.0.0.0' || $ip === '127.0.0.1') {
                continue;
            }

            $validDevices[$sn] = $device;

            $deviceFilterPins = [];
            if (!empty($filterPins)) {
                foreach ($users as $u) {
                    $resolvedPin = $this->resolveTargetPin($device, $u);
                    if ($resolvedPin !== null) {
                        $deviceFilterPins[] = $resolvedPin;
                    }
                }
                $deviceFilterPins = array_values(array_unique($deviceFilterPins));
            }
            $deviceFilterPinsBySn[$sn] = $deviceFilterPins;
        }

        if (count($validDevices) > 1) {
            $this->line('Querying ' . count($validDevices) . ' device(s) concurrently via TAD/SOAP (curl_multi)...');
        }

        $snapshotsBySn = !empty($validDevices)
            ? $this->fetchAllDeviceSnapshots(array_values($validDevices), $deviceFilterPinsBySn, $timeout)
            : [];

        foreach ($devices as $device) {
            $sn = $device->serial_number;
            $devName = $device->device_name ?? $sn;
            $ip = (string)($device->ip_address ?? '');

            $this->newLine();
            $this->line("<fg=cyan;options=bold>Inspecting [{$devName}] (SN: {$sn} | IP: {$ip})...</>");

            if ($ip === '' || $ip === '0.0.0.0' || $ip === '127.0.0.1') {
                $this->warn("Skipping [{$devName}] ({$sn}): Invalid or missing IP address ({$ip}).");
                $totalDevicesSkippedOffline++;
                $deviceSummaryRows[] = [
                    'device' => "{$devName} ({$sn})",
                    'status' => 'SKIPPED (No IP)',
                    'missing_users' => '-',
                    'profile_fixes' => '-',
                    'missing_fps' => '-',
                    'changed_fps' => '-',
                    'ghost_fps' => '-',
                    'up_to_date' => '-',
                    'commands' => 0,
                ];
                continue;
            }

            $snapshot = $snapshotsBySn[$sn] ?? null;

            if ($snapshot === null) {
                $this->warn("Skipping [{$devName}] ({$sn} @ {$ip}): Device is offline or unreachable via SOAP.");
                $totalDevicesSkippedOffline++;
                $deviceSummaryRows[] = [
                    'device' => "{$devName} ({$sn})",
                    'status' => 'OFFLINE / SKIPPED',
                    'missing_users' => '-',
                    'profile_fixes' => '-',
                    'missing_fps' => '-',
                    'changed_fps' => '-',
                    'ghost_fps' => '-',
                    'up_to_date' => '-',
                    'commands' => 0,
                ];
                continue;
            }

            $totalDevicesInspected++;
            $devUserCount = count($snapshot['users']);
            $devTplPinCount = count($snapshot['templates']);
            $this->line("  Live device snapshot loaded: {$devUserCount} user(s), templates for {$devTplPinCount} PIN(s).");

            $stats = [
                'missing_users' => 0,
                'profile_fixes' => 0,
                'missing_fps' => 0,
                'changed_fps' => 0,
                'ghost_fps' => 0,
                'up_to_date' => 0,
                'commands' => 0,
            ];

            $batch = [];
            $devicePushEvents = [];

            foreach ($users as $user) {
                $diff = $this->diffUserAgainstDevice($user, $device, $snapshot, $cleanGhosts);
                if ($diff === null) {
                    // User has no applicable PIN for this device (e.g., HRBLIZ device without hrbliz_biometric_id)
                    continue;
                }

                if (empty($diff['commands'])) {
                    $stats['up_to_date']++;
                    continue;
                }

                if ($diff['is_missing_user']) {
                    $stats['missing_users']++;
                }
                if ($diff['has_profile_mismatch']) {
                    $stats['profile_fixes']++;
                }
                $stats['missing_fps'] += $diff['missing_fp_count'];
                $stats['changed_fps'] += $diff['changed_fp_count'];
                $stats['ghost_fps'] += $diff['ghost_fp_count'];

                $cmdCount = count($diff['commands']);
                $stats['commands'] += $cmdCount;

                foreach ($diff['commands'] as $cmd) {
                    $batch[] = [
                        'device_sn' => $sn,
                        'command' => $cmd,
                    ];
                }

                $devicePushEvents[] = [
                    'pin' => $diff['pin'],
                    'name' => $user->name,
                    'cmd_count' => $cmdCount,
                ];

                if ($showTable && count($detailRows) < 500) {
                    $detailRows[] = [
                        'device' => $devName,
                        'pin' => $diff['pin'],
                        'name' => $user->name ?? 'Unknown',
                        'reasons' => implode('; ', $diff['reasons']),
                        'commands' => $cmdCount,
                    ];
                }
            }

            $queuedForDevice = 0;
            if (!$dryRun && !empty($batch)) {
                $queuedForDevice = $this->commandService->queueCommandsBatch($batch);
                $totalCommandsQueued += $queuedForDevice;

                foreach ($devicePushEvents as $ev) {
                    RegistrationLogger::logPushSync(
                        $ev['pin'],
                        $ev['name'],
                        $device,
                        $ev['cmd_count']
                    );
                }
            }

            $statusText = $stats['commands'] === 0
                ? 'IN SYNC'
                : ($dryRun ? 'DIFF FOUND (DRY-RUN)' : 'QUEUED');

            $deviceSummaryRows[] = [
                'device' => "{$devName} ({$sn})",
                'status' => $statusText,
                'missing_users' => $stats['missing_users'],
                'profile_fixes' => $stats['profile_fixes'],
                'missing_fps' => $stats['missing_fps'],
                'changed_fps' => $stats['changed_fps'],
                'ghost_fps' => $stats['ghost_fps'],
                'up_to_date' => $stats['up_to_date'],
                'commands' => $dryRun ? $stats['commands'] : $queuedForDevice,
            ];
        }

        $this->newLine();
        $this->info('=== DELTA SYNC SUMMARY ===');
        $this->table(
            ['Device', 'Status', 'Missing Users', 'Profile Fixes', 'Missing FPs', 'Changed FPs', 'Ghost FPs', 'Up-to-Date', $dryRun ? 'Would Queue' : 'Queued Cmds'],
            $deviceSummaryRows
        );

        if ($showTable && !empty($detailRows)) {
            $this->newLine();
            $this->info('=== PER-PIN DIFFERENCES' . (count($detailRows) >= 500 ? ' (First 500)' : '') . ' ===');
            $this->table(
                ['Device', 'PIN', 'Name', 'Detected Differences', 'Commands'],
                $detailRows
            );
        }

        $this->newLine();
        if ($dryRun) {
            $wouldQueue = array_sum(array_map(fn($r) => (int)$r['commands'], $deviceSummaryRows));
            $this->info("Dry-run complete across {$totalDevicesInspected} online device(s) ({$totalDevicesSkippedOffline} skipped/offline). {$wouldQueue} command(s) would be queued.");
        } else {
            $today = now()->format('Y-m-d');
            $this->info("Successfully queued {$totalCommandsQueued} delta command(s) across {$totalDevicesInspected} online device(s) ({$totalDevicesSkippedOffline} skipped/offline).");
            if ($totalCommandsQueued > 0) {
                $this->line("Push audit log written to: storage/logs/sync_pushed_{$today}.txt");
                $this->line('Target devices will download and apply the missing updates automatically upon their next poll.');
            }
        }

        return 0;
    }

    /**
     * Resolve target devices while enforcing HRBLIZ / receiver_by_default send-only guards.
     *
     * @return \Illuminate\Support\Collection<int, Devices>|null
     */
    protected function resolveTargetDevices(?string $deviceSn, bool $allDevices)
    {
        if ($allDevices) {
            $query = Devices::where('is_active', 1)
                ->whereNotNull('serial_number')
                ->where('serial_number', '!=', '')
                ->where('serial_number', '!=', 'Fail!');

            if (Schema::hasColumn('devices', 'is_hrbliz') && Schema::hasColumn('devices', 'receiver_by_default')) {
                $query->canReceiveSync();
            } elseif (Schema::hasColumn('devices', 'receiver_by_default')) {
                $query->where(function ($q) {
                    $q->whereNull('receiver_by_default')->orWhere('receiver_by_default', 1);
                });
            }

            return $query->get()->unique('serial_number')->values();
        }

        $device = Devices::where('serial_number', $deviceSn)->first();
        if (!$device) {
            $this->error("Device with serial number {$deviceSn} not found.");
            return null;
        }

        if ((bool)($device->is_hrbliz ?? false) && !$device->canReceiveSync()) {
            $this->error("Cannot sync to device [{$deviceSn}]: Device is configured as HRBLIZ with receiver_by_default = 0 (send-only mode). Provisioning cannot run unless receiver_by_default is set to 1.");
            return null;
        }

        if (Schema::hasColumn('devices', 'receiver_by_default') && !$device->canReceiveSync()) {
            $this->error("Cannot sync to device [{$deviceSn}]: Device has receiver_by_default set to 0 (attend-only mode). Provisioning cannot run unless receiver_by_default is set to 1.");
            return null;
        }

        return collect([$device]);
    }

    /**
     * Query enrolled users from the central biometrics table.
     *
     * @param array<int, string> $filterPins
     * @return \Illuminate\Support\Collection<int, Biometrics>
     */
    protected function fetchDbUsers(array $filterPins)
    {
        $hasFaceCol = Schema::hasColumn('biometrics', 'face');
        $hasPhotoCol = Schema::hasColumn('biometrics', 'biophoto');

        $usersQuery = Biometrics::where(function ($q) use ($hasFaceCol, $hasPhotoCol) {
            $q->where(function ($sub) {
                $sub->whereNotNull('biometric')
                    ->where('biometric', '!=', 'NOT_YET_REGISTERED')
                    ->where('biometric', '!=', '');
            });

            if ($hasFaceCol) {
                $q->orWhere(function ($sub) {
                    $sub->whereNotNull('face')
                        ->where('face', '!=', '');
                });
            }

            if ($hasPhotoCol) {
                $q->orWhere(function ($sub) {
                    $sub->whereNotNull('biophoto')
                        ->where('biophoto', '!=', '');
                });
            }
        });

        if (!empty($filterPins)) {
            $hasHrblizIdCol = Schema::hasColumn('biometrics', 'hrbliz_biometric_id');
            $usersQuery->where(function ($q) use ($filterPins, $hasHrblizIdCol) {
                $q->whereIn('biometric_id', $filterPins);
                if ($hasHrblizIdCol) {
                    $q->orWhereIn('hrbliz_biometric_id', $filterPins);
                }
            });
        }

        return $usersQuery->orderBy('biometric_id', 'asc')->get();
    }

    /**
     * Resolve the target PIN for a given device & user model.
     */
    protected function resolveTargetPin(Devices $device, Biometrics $user): ?int
    {
        if ((bool)($device->is_hrbliz ?? false)) {
            $hrblizPin = (int)($user->hrbliz_biometric_id ?? 0);
            return $hrblizPin > 0 ? $hrblizPin : null;
        }

        $pin = (int)($user->biometric_id ?? 0);
        return $pin > 0 ? $pin : null;
    }

    /**
     * Fetch live snapshots across multiple devices concurrently using curl_multi
     * so --all-devices finishes well within HTTP/nginx gateway timeouts.
     *
     * @param array<int, Devices> $devices
     * @param array<string, array<int, int>> $deviceFilterPinsBySn
     * @return array<string, array{users: array<int, array<string, mixed>>, templates: array<int, array<int, string>>}|null>
     */
    protected function fetchAllDeviceSnapshots(array $devices, array $deviceFilterPinsBySn, int $timeout): array
    {
        // Respect subclass overrides of fetchDeviceSnapshot (e.g., in unit/feature tests)
        $isOverridden = (new \ReflectionMethod($this, 'fetchDeviceSnapshot'))->getDeclaringClass()->getName() !== self::class;
        if ($isOverridden || !function_exists('curl_multi_init')) {
            $results = [];
            foreach ($devices as $device) {
                $sn = (string)$device->serial_number;
                $results[$sn] = $this->fetchDeviceSnapshot($device, $deviceFilterPinsBySn[$sn] ?? [], $timeout);
            }
            return $results;
        }

        $connectTimeout = max(1, min($timeout, 2));
        $userReadTimeout = max($timeout, 15);
        $tplReadTimeout = max($timeout, 25);

        $snapshots = [];
        $internalMaps = [];
        $onlineDevices = [];
        $userRequests = [];

        // Phase 1: Fetch user info from all devices concurrently
        foreach ($devices as $device) {
            $sn = (string)$device->serial_number;
            $comKey = (int)($device->com_key ?? 0);
            $filterPins = $deviceFilterPinsBySn[$sn] ?? [];
            $useSinglePin = !empty($filterPins) && count($filterPins) <= 15;

            if ($useSinglePin) {
                foreach ($filterPins as $pin) {
                    $xml = "<GetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$pin}</PIN></Arg></GetUserInfo>";
                    $userRequests["{$sn}|{$pin}"] = $this->buildSoapCurlRequest($device, $xml, $connectTimeout, $userReadTimeout);
                }
            } else {
                $xml = "<GetAllUserInfo><ArgComKey>{$comKey}</ArgComKey></GetAllUserInfo>";
                $userRequests[$sn] = $this->buildSoapCurlRequest($device, $xml, $connectTimeout, $userReadTimeout);
            }
        }

        $userResponses = $this->executeCurlMulti($userRequests);

        foreach ($devices as $device) {
            $sn = (string)$device->serial_number;
            $filterPins = $deviceFilterPinsBySn[$sn] ?? [];
            $useSinglePin = !empty($filterPins) && count($filterPins) <= 15;

            $users = [];
            $internalToCanonical = [];
            $hadAnyResponse = false;

            if ($useSinglePin) {
                foreach ($filterPins as $pin) {
                    $body = $userResponses["{$sn}|{$pin}"]['body'] ?? '';
                    if ($body !== '') {
                        $hadAnyResponse = true;
                        $this->parseUserInfoRows($body, $users, $internalToCanonical);
                    }
                }
            } else {
                $body = $userResponses[$sn]['body'] ?? '';
                if ($body !== '') {
                    $hadAnyResponse = true;
                    $this->parseUserInfoRows($body, $users, $internalToCanonical);
                }
            }

            if (!$hadAnyResponse) {
                $snapshots[$sn] = null;
                continue;
            }

            $onlineDevices[$sn] = $device;
            $internalMaps[$sn] = $internalToCanonical;
            $snapshots[$sn] = [
                'users' => $users,
                'templates' => [],
            ];
        }

        if (empty($onlineDevices)) {
            return $snapshots;
        }

        // Phase 2: Fetch fingerprint templates from all online devices concurrently
        $tplRequests = [];
        $tplRequestMeta = [];

        foreach ($onlineDevices as $sn => $device) {
            $comKey = (int)($device->com_key ?? 0);
            $filterPins = $deviceFilterPinsBySn[$sn] ?? [];
            $useSinglePin = !empty($filterPins) && count($filterPins) <= 15;

            if ($useSinglePin) {
                $users = $snapshots[$sn]['users'];
                foreach ($filterPins as $pin) {
                    $candidatePins = [$pin];
                    if (isset($users[$pin]['pin1']) && (int)$users[$pin]['pin1'] > 0) {
                        $candidatePins[] = (int)$users[$pin]['pin1'];
                    }
                    if (isset($users[$pin]['pin2']) && (int)$users[$pin]['pin2'] > 0) {
                        $candidatePins[] = (int)$users[$pin]['pin2'];
                    }
                    $candidatePins = array_values(array_unique($candidatePins));

                    foreach ($candidatePins as $qPin) {
                        $reqKey = "{$sn}|{$pin}|{$qPin}";
                        $xml = "<GetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$qPin}</PIN></Arg></GetUserTemplate>";
                        $tplRequests[$reqKey] = $this->buildSoapCurlRequest($device, $xml, $connectTimeout, $tplReadTimeout);
                        $tplRequestMeta[$reqKey] = ['sn' => $sn, 'forced_pin' => $pin];
                    }
                }
            } else {
                $xml = "<GetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>All</PIN></Arg></GetUserTemplate>";
                $tplRequests[$sn] = $this->buildSoapCurlRequest($device, $xml, $connectTimeout, $tplReadTimeout);
                $tplRequestMeta[$sn] = ['sn' => $sn, 'forced_pin' => null];
            }
        }

        $tplResponses = !empty($tplRequests) ? $this->executeCurlMulti($tplRequests) : [];

        foreach ($tplResponses as $reqKey => $res) {
            $body = $res['body'] ?? '';
            if ($body === '') {
                continue;
            }
            $meta = $tplRequestMeta[$reqKey];
            $sn = $meta['sn'];
            $this->parseTemplateRows($body, $snapshots[$sn]['templates'], $internalMaps[$sn], $meta['forced_pin']);
        }

        return $snapshots;
    }

    /**
     * Build a raw SOAP HTTP POST request descriptor for curl_multi.
     */
    protected function buildSoapCurlRequest(Devices $device, string $xmlBody, int $connectTimeout, int $readTimeout): array
    {
        $ip = (string)($device->ip_address ?? '0.0.0.0');
        $soapPort = (int)($device->soap_port ?: 80);
        $payload = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
            . trim(str_replace(["\n", "\r"], '', $xmlBody));

        return [
            'url' => "http://{$ip}:{$soapPort}/iWsService",
            'body' => $payload,
            'headers' => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: ""',
            ],
            'connect_timeout' => $connectTimeout,
            'timeout' => $readTimeout,
        ];
    }

    /**
     * Execute multiple SOAP HTTP requests concurrently via curl_multi.
     *
     * @param array<string, array<string, mixed>> $requests
     * @return array<string, array{body: string, error: string}>
     */
    protected function executeCurlMulti(array $requests): array
    {
        $mh = curl_multi_init();
        $handles = [];
        $results = [];

        foreach ($requests as $key => $req) {
            $ch = curl_init($req['url']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $req['body'],
                CURLOPT_HTTPHEADER => $req['headers'],
                CURLOPT_CONNECTTIMEOUT => max(1, (int)($req['connect_timeout'] ?? 2)),
                CURLOPT_TIMEOUT => max(1, (int)($req['timeout'] ?? 15)),
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }

        do {
            $status = curl_multi_exec($mh, $active);
            if ($active && curl_multi_select($mh, 0.2) === -1) {
                usleep(10000);
            }
        } while ($active && $status === CURLM_OK);

        foreach ($handles as $key => $ch) {
            $body = curl_multi_getcontent($ch);
            $err = curl_error($ch);
            $results[$key] = [
                'body' => is_string($body) ? $body : '',
                'error' => $err,
            ];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        return $results;
    }

    /**
     * Fetch a live snapshot of users and fingerprint templates from a physical ZKTeco device via SOAP.
     * Returns null if the device is offline or unreachable.
     *
     * @param array<int, int> $filterPins
     * @return array{users: array<int, array<string, mixed>>, templates: array<int, array<int, string>>}|null
     */
    protected function fetchDeviceSnapshot(Devices $device, array $filterPins, int $timeout): ?array
    {
        if (!class_exists(\SoapClient::class)) {
            return null;
        }

        $ip = (string)($device->ip_address ?? '');
        $soapPort = (int)($device->soap_port ?: 80);
        $comKey = (int)($device->com_key ?? 0);

        // Fast TCP reachability probe so offline devices fail quickly
        $errno = 0;
        $errstr = '';
        $sock = @fsockopen($ip, $soapPort, $errno, $errstr, min($timeout, 3));
        if (!$sock) {
            return null;
        }
        @fclose($sock);

        try {
            $location = "http://{$ip}:{$soapPort}/iWsService";
            $soapClient = new \SoapClient(null, [
                'location' => $location,
                'uri' => 'http://www.zksoftware/Service/message/',
                'connection_timeout' => $timeout,
                'exceptions' => true,
            ]);

            $useSinglePinQueries = !empty($filterPins) && count($filterPins) <= 15;
            $users = [];
            $internalToCanonicalPin = [];

            // 1. Fetch users
            if ($useSinglePinQueries) {
                foreach ($filterPins as $pin) {
                    $xml = "<GetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$pin}</PIN></Arg></GetUserInfo>";
                    $resp = $soapClient->__doRequest($xml, $location, '', SOAP_1_1);
                    if ($resp === null || $resp === '') {
                        return null;
                    }
                    $this->parseUserInfoRows($resp, $users, $internalToCanonicalPin);
                }
            } else {
                $xml = "<GetAllUserInfo><ArgComKey>{$comKey}</ArgComKey></GetAllUserInfo>";
                $resp = $soapClient->__doRequest($xml, $location, '', SOAP_1_1);
                if ($resp === null || $resp === '') {
                    return null;
                }
                $this->parseUserInfoRows($resp, $users, $internalToCanonicalPin);
            }

            // 2. Fetch fingerprint templates
            $templates = [];
            if ($useSinglePinQueries) {
                foreach ($filterPins as $pin) {
                    $candidatePins = [$pin];
                    if (isset($users[$pin]['pin1']) && (int)$users[$pin]['pin1'] > 0) {
                        $candidatePins[] = (int)$users[$pin]['pin1'];
                    }
                    if (isset($users[$pin]['pin2']) && (int)$users[$pin]['pin2'] > 0) {
                        $candidatePins[] = (int)$users[$pin]['pin2'];
                    }
                    $candidatePins = array_values(array_unique($candidatePins));

                    foreach ($candidatePins as $qPin) {
                        $xml = "<GetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$qPin}</PIN></Arg></GetUserTemplate>";
                        $resp = $soapClient->__doRequest($xml, $location, '', SOAP_1_1);
                        if (!empty($resp)) {
                            $this->parseTemplateRows($resp, $templates, $internalToCanonicalPin, $pin);
                        }
                    }
                }
            } else {
                $xml = "<GetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>All</PIN></Arg></GetUserTemplate>";
                $resp = $soapClient->__doRequest($xml, $location, '', SOAP_1_1);
                if (!empty($resp)) {
                    $this->parseTemplateRows($resp, $templates, $internalToCanonicalPin, null);
                }
            }

            return [
                'users' => $users,
                'templates' => $templates,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Parse <Row> elements from SOAP GetAllUserInfo / GetUserInfo response.
     *
     * @param array<int, array<string, mixed>> $users
     * @param array<int, int> $internalToCanonicalPin
     */
    protected function parseUserInfoRows(string $xmlResponse, array &$users, array &$internalToCanonicalPin): void
    {
        if (!preg_match_all('/<Row>(.*?)<\/Row>/s', $xmlResponse, $rowMatches)) {
            return;
        }

        foreach ($rowMatches[1] as $rowXml) {
            $pin1 = (int)$this->extractXmlTag($rowXml, 'PIN');
            $pin2 = (int)$this->extractXmlTag($rowXml, 'PIN2');
            $canonicalPin = $pin2 > 0 ? $pin2 : $pin1;

            if ($canonicalPin <= 0) {
                continue;
            }

            $rawPri = (int)$this->extractXmlTag($rowXml, 'Privilege');
            $normalizedPri = ($rawPri === 1 || $rawPri === 14) ? 14 : 0;

            $rawName = html_entity_decode(trim($this->extractXmlTag($rowXml, 'Name')), ENT_QUOTES | ENT_XML1, 'UTF-8');

            $record = [
                'pin1' => $pin1,
                'pin2' => $pin2,
                'name' => $this->sanitizeUtf8($rawName),
                'privilege' => $normalizedPri,
                'group' => $this->sanitizeUtf8(trim($this->extractXmlTag($rowXml, 'Group'))),
                'tz1' => $this->sanitizeUtf8(trim($this->extractXmlTag($rowXml, 'TZ1'))),
                'tz2' => $this->sanitizeUtf8(trim($this->extractXmlTag($rowXml, 'TZ2'))),
                'tz3' => $this->sanitizeUtf8(trim($this->extractXmlTag($rowXml, 'TZ3'))),
            ];

            $users[$canonicalPin] = $record;
            if ($pin1 > 0) {
                $internalToCanonicalPin[$pin1] = $canonicalPin;
                if (!isset($users[$pin1])) {
                    $users[$pin1] = $record;
                }
            }
            if ($pin2 > 0) {
                $internalToCanonicalPin[$pin2] = $canonicalPin;
            }
        }
    }

    /**
     * Parse <Row> elements from SOAP GetUserTemplate response.
     *
     * @param array<int, array<int, string>> $templates
     * @param array<int, int> $internalToCanonicalPin
     */
    protected function parseTemplateRows(string $xmlResponse, array &$templates, array $internalToCanonicalPin, ?int $forcedPin): void
    {
        if (!preg_match_all('/<Row>(.*?)<\/Row>/s', $xmlResponse, $rowMatches)) {
            return;
        }

        foreach ($rowMatches[1] as $rowXml) {
            $rowPin = (int)$this->extractXmlTag($rowXml, 'PIN');
            $fidStr = $this->extractXmlTag($rowXml, 'FingerID');
            if ($fidStr === '') {
                $fidStr = $this->extractXmlTag($rowXml, 'FID');
            }
            $tmp = $this->extractXmlTag($rowXml, 'Template');
            if ($tmp === '') {
                $tmp = $this->extractXmlTag($rowXml, 'TMP');
            }

            $normalizedTmp = $this->normalizeTemplate($tmp);
            if ($fidStr === '' || $normalizedTmp === '') {
                continue;
            }

            $canonicalPin = $forcedPin ?? ($internalToCanonicalPin[$rowPin] ?? $rowPin);
            if ($canonicalPin <= 0) {
                continue;
            }

            $fid = (int)$fidStr;
            $templates[$canonicalPin][$fid] = $normalizedTmp;
        }
    }

    /**
     * Extract a simple XML tag value from a SOAP row snippet.
     */
    protected function extractXmlTag(string $xml, string $tag): string
    {
        if (preg_match('/<' . preg_quote($tag, '/') . '>(.*?)<\/' . preg_quote($tag, '/') . '>/s', $xml, $m)) {
            return $m[1];
        }
        return '';
    }

    /**
     * Ensure any string read from ZKTeco SOAP/firmware or DB is valid UTF-8
     * (converts legacy Windows-1252/Latin-1 bytes like Ñ and strips NUL/broken trailing bytes).
     */
    protected function sanitizeUtf8(string $value): string
    {
        $value = str_replace("\0", '', $value);

        if ($value === '') {
            return '';
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            if (is_string($converted) && mb_check_encoding($converted, 'UTF-8')) {
                $value = $converted;
            } else {
                $value = mb_scrub($value, 'UTF-8');
            }
        }

        return trim($value);
    }

    /**
     * Normalize template string for reliable content comparison.
     */
    protected function normalizeTemplate(?string $template): string
    {
        if ($template === null) {
            return '';
        }
        return preg_replace('/\s+/', '', trim($template)) ?? '';
    }

    /**
     * Compare a central DB user record against a device's live snapshot and generate ONLY the delta commands.
     *
     * @param array{users: array<int, array<string, mixed>>, templates: array<int, array<int, string>>} $snapshot
     * @return array{
     *     pin: int,
     *     is_missing_user: bool,
     *     has_profile_mismatch: bool,
     *     missing_fp_count: int,
     *     changed_fp_count: int,
     *     ghost_fp_count: int,
     *     reasons: array<int, string>,
     *     commands: array<int, string>
     * }|null
     */
    protected function diffUserAgainstDevice(Biometrics $user, Devices $device, array $snapshot, bool $cleanGhosts): ?array
    {
        $pin = $this->resolveTargetPin($device, $user);
        if ($pin === null) {
            return null;
        }

        $expectedName = $this->sanitizeUtf8((string)($user->name ?? 'Unknown'));
        if ($expectedName === '') {
            $expectedName = 'Unknown';
        }
        $expectedPri = ((int)($user->privilege ?? 0) === 1 || (int)($user->privilege ?? 0) === 14) ? 14 : 0;

        // Collect algorithm-compatible DB fingerprint templates keyed by slot (0-9)
        $dbTemplates = [];
        $targetAlgo = $device->getFingerprintAlgorithm();
        if (!empty($user->biometric) && $user->biometric !== 'NOT_YET_REGISTERED') {
            $rawTemplates = $user->getTemplatesForAlgorithm($targetAlgo);
            foreach ($rawTemplates as $t) {
                $fid = (int)($t['Finger_ID'] ?? $t['FID'] ?? 0);
                $rawTmp = (string)($t['Template'] ?? $t['TMP'] ?? '');
                $normTmp = $this->normalizeTemplate($rawTmp);
                if ($normTmp !== '') {
                    $dbTemplates[$fid] = [
                        'fid' => $fid,
                        'size' => $t['Size'] ?? strlen($rawTmp),
                        'valid' => $t['Valid'] ?? '1',
                        'raw' => $rawTmp,
                        'normalized' => $normTmp,
                    ];
                }
            }
        }

        $devUser = $snapshot['users'][$pin] ?? null;
        $devTemplates = $snapshot['templates'][$pin] ?? [];

        $commands = [];
        $reasons = [];
        $isMissingUser = false;
        $hasProfileMismatch = false;
        $missingFpCount = 0;
        $changedFpCount = 0;
        $ghostFpCount = 0;

        if ($devUser === null) {
            // User does not exist on device at all -> full provision (without blind 10-slot deletes)
            $isMissingUser = true;
            $reasons[] = 'Missing user';

            $provisionCommands = $this->syncService->generateUserProvisionCommands($user, false, $device);
            foreach ($provisionCommands as $cmd) {
                $commands[] = $cmd;
            }
            $missingFpCount = count($dbTemplates);
            if ($missingFpCount > 0) {
                $reasons[] = "{$missingFpCount} FP(s)";
            }

            // If device somehow had orphaned templates for this PIN not in DB, clean only those exact slots
            if ($cleanGhosts && !empty($dbTemplates) && !empty($devTemplates)) {
                foreach (array_keys($devTemplates) as $devFid) {
                    if (!isset($dbTemplates[(int)$devFid])) {
                        $commands[] = "DATA DELETE FINGERTMP\tPIN={$pin}\tFID={$devFid}";
                        $ghostFpCount++;
                    }
                }
                if ($ghostFpCount > 0) {
                    $reasons[] = "Clean {$ghostFpCount} ghost FP(s)";
                }
            }
        } else {
            // User exists on device -> check profile mismatches
            $profileMismatches = [];

            $devName = trim((string)($devUser['name'] ?? ''));
            if ($devName !== $expectedName) {
                $profileMismatches[] = "Name ('{$devName}' -> '{$expectedName}')";
            }

            $devPri = ((int)($devUser['privilege'] ?? 0) === 1 || (int)($devUser['privilege'] ?? 0) === 14) ? 14 : 0;
            if ($devPri !== $expectedPri) {
                $profileMismatches[] = "Pri ({$devPri} -> {$expectedPri})";
            }

            $devGrp = trim((string)($devUser['group'] ?? ''));
            if ($devGrp !== '' && $devGrp !== '1') {
                $profileMismatches[] = "Grp ({$devGrp} -> 1)";
            }

            $devTz1 = trim((string)($devUser['tz1'] ?? ''));
            $devTz2 = trim((string)($devUser['tz2'] ?? ''));
            if (($devTz1 !== '' || $devTz2 !== '') && !\App\Services\BiometricSyncService::isValidSoapTimeZones(1, (int)$devTz1, (int)$devTz2)) {
                $profileMismatches[] = "TZ ({$devTz1}/{$devTz2} -> 0/0)";
            }

            if (!empty($profileMismatches)) {
                $hasProfileMismatch = true;
                $reasons[] = 'Profile: ' . implode(', ', $profileMismatches);
                $commands[] = "DATA USER PIN={$pin}\tPIN2={$pin}\tName={$expectedName}\tPri={$expectedPri}\tPasswd=\tCard=0\tGrp=1\tTZ=" . \App\Services\BiometricSyncService::VALID_ADMS_TZ;
            }

            // Check missing or changed fingerprint templates
            $missingSlots = [];
            $changedSlots = [];

            foreach ($dbTemplates as $fid => $tpl) {
                if (!isset($devTemplates[$fid])) {
                    $missingFpCount++;
                    $missingSlots[] = $fid;
                    $commands[] = "DATA UPDATE fingertmp\tPIN={$pin}\tFID={$fid}\tSize={$tpl['size']}\tValid={$tpl['valid']}\tTMP={$tpl['raw']}";
                } elseif ($devTemplates[$fid] !== $tpl['normalized']) {
                    $changedFpCount++;
                    $changedSlots[] = $fid;
                    $commands[] = "DATA UPDATE fingertmp\tPIN={$pin}\tFID={$fid}\tSize={$tpl['size']}\tValid={$tpl['valid']}\tTMP={$tpl['raw']}";
                }
            }

            if (!empty($missingSlots)) {
                $reasons[] = 'Missing FP slot(s): ' . implode(',', $missingSlots);
            }
            if (!empty($changedSlots)) {
                $reasons[] = 'Changed FP slot(s): ' . implode(',', $changedSlots);
            }

            // Auto-clean ghost finger slots for synced users (only slots present on device that are not in DB)
            if ($cleanGhosts && !empty($dbTemplates) && !empty($devTemplates)) {
                $ghostSlots = [];
                foreach (array_keys($devTemplates) as $devFid) {
                    $devFidInt = (int)$devFid;
                    if (!isset($dbTemplates[$devFidInt])) {
                        $ghostFpCount++;
                        $ghostSlots[] = $devFidInt;
                        $commands[] = "DATA DELETE FINGERTMP\tPIN={$pin}\tFID={$devFidInt}";
                    }
                }
                if (!empty($ghostSlots)) {
                    $reasons[] = 'Ghost FP slot(s): ' . implode(',', $ghostSlots);
                }
            }
        }

        return [
            'pin' => $pin,
            'is_missing_user' => $isMissingUser,
            'has_profile_mismatch' => $hasProfileMismatch,
            'missing_fp_count' => $missingFpCount,
            'changed_fp_count' => $changedFpCount,
            'ghost_fp_count' => $ghostFpCount,
            'reasons' => $reasons,
            'commands' => $commands,
        ];
    }
}
