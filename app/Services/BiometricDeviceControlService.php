<?php

namespace App\Services;

use App\Models\Biometrics;
use App\Models\Devices;
use App\Models\EmployeeProfile;
use Illuminate\Support\Facades\Log;
use TADPHP\TAD;
use TADPHP\TADFactory;

/**
 * Dual-path ZKTeco device communication service (ADMS push queue + direct TAD-PHP SOAP / UDP).
 * Mirrors UMIS BioControl logic natively inside DTRService.
 */
class BiometricDeviceControlService
{
    public function __construct(
        protected ?DeviceCommandService $commandService = null,
        protected ?BiometricSyncService $syncService = null
    ) {
        $this->commandService = $commandService ?? app(DeviceCommandService::class);
        $this->syncService = $syncService ?? app(BiometricSyncService::class);
    }

    /**
     * Create and verify a live TAD-PHP connection to a ZKTeco device.
     */
    public function connectTad(Devices|array $device): TAD|false
    {
        if (app()->runningUnitTests()) {
            return false;
        }

        $ip = is_array($device) ? (string) ($device['ip_address'] ?? '') : (string) ($device->ip_address ?? '');
        if (empty($ip) || $ip === '0.0.0.0' || $ip === '127.0.0.1' || !class_exists(\SoapClient::class)) {
            return false;
        }

        try {
            $options = [
                'ip' => $ip,
                'com_key' => (int) (is_array($device) ? ($device['com_key'] ?? 0) : ($device->com_key ?? 0)),
                'description' => 'TAD1',
                'soap_port' => (int) (is_array($device) ? ($device['soap_port'] ?? 80) : ($device->soap_port ?? 80)),
                'udp_port' => (int) (is_array($device) ? ($device['udp_port'] ?? 4370) : ($device->udp_port ?? 4370)),
                'connection_timeout' => 2,
                'encoding' => 'utf-8',
            ];

            $tad = (new TADFactory($options))->get_instance();
            if ($tad->is_alive()) {
                return $tad;
            }
        } catch (\Throwable $e) {
            Log::channel('device_logs')->warning("BiometricDeviceControlService::connectTad failed for {$ip}: {$e->getMessage()}");
        }

        return false;
    }

    /**
     * Set user info on a device via raw SOAP <SetUserInfo> WITHOUT calling <DeleteUser>.
     * Hardware-verified against ZKTeco uFace202 Plus (ZMM720_TFT) and uFace800 (ZMM220_TFT):
     *   - SOAP <TZ1> maps to TimeZones[0] (UseOwnTZ: 0 = inherit Group 1's 24/7 TZ #1)
     *   - SOAP <TZ2> maps to TimeZones[1] (Personal TZ1: 1 = 24/7 TZ #1)
     *   - SOAP <TZ3> maps to TimeZones[2] (Personal TZ2: 0)
     * Sending <TZ1>1</TZ1><TZ2>0</TZ2> sets UseOwnTZ=1 & PersonalTZ1=0, causing "Invalid time period"!
     * Also preserves any existing internal <PIN> mapped to <PIN2> and calls <RefreshDB> immediately.
     */
    public function setUserInfoWithoutDelete(Devices|array $device, string $pin, string $name, int $privilege = 0): bool
    {
        if (app()->runningUnitTests()) {
            return false;
        }

        $ip = is_array($device) ? (string) ($device['ip_address'] ?? '') : (string) ($device->ip_address ?? '');
        $comKey = (int) (is_array($device) ? ($device['com_key'] ?? 0) : ($device->com_key ?? 0));
        $soapPort = (int) (is_array($device) ? ($device['soap_port'] ?? 80) : ($device->soap_port ?? 80));
        $devPriv = ($privilege === 1 || $privilege === 14) ? 14 : 0;

        if (empty($ip) || $ip === '0.0.0.0' || $ip === '127.0.0.1' || !class_exists(\SoapClient::class)) {
            return false;
        }

        try {
            $escapedName = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $location = "http://{$ip}:{$soapPort}/iWsService";
            $soapClient = new \SoapClient(null, [
                'location' => $location,
                'uri' => 'http://www.zksoftware/Service/message/',
                'connection_timeout' => 2,
                'exceptions' => true,
            ]);

            // Resolve existing internal <PIN> if the user already exists under <PIN2> so we update in-place
            // without creating a duplicate internal record or detaching existing fingerprint templates.
            $internalPin = $pin;
            try {
                $lookupXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                    . "<GetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$pin}</PIN></Arg></GetUserInfo>";
                $lookupResp = (string) $soapClient->__doRequest($lookupXml, $location, '', SOAP_1_1);
                if (preg_match('/<PIN>(\d+)<\/PIN>/', $lookupResp, $pinMatch) && (int) $pinMatch[1] > 0) {
                    $internalPin = $pinMatch[1];
                }
            } catch (\Throwable) {
            }

            $xml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                . "<SetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg>"
                . "<PIN>{$internalPin}</PIN>"
                . "<Name>{$escapedName}</Name>"
                . "<Password></Password>"
                . "<Group>1</Group>"
                . "<Privilege>{$devPriv}</Privilege>"
                . "<Card>0</Card>"
                . "<PIN2>{$pin}</PIN2>"
                . "<TZ1>0</TZ1><TZ2>1</TZ2><TZ3>0</TZ3>"
                . "</Arg></SetUserInfo>";

            $resp = $soapClient->__doRequest($xml, $location, '', SOAP_1_1);

            if (!empty($resp)) {
                // Flush device user/access-control DB in RAM so Group=1 & TZ=0000000100000000 apply immediately
                $refreshXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                    . "<RefreshDB><ArgComKey>{$comKey}</ArgComKey></RefreshDB>";
                $soapClient->__doRequest($refreshXml, $location, '', SOAP_1_1);

                return true;
            }

            return false;
        } catch (\Throwable $e) {
            Log::channel('device_logs')->warning("BiometricDeviceControlService::setUserInfoWithoutDelete failed for {$ip}: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Send ZKTeco CMD_STARTENROLL (61) over UDP port 4370 to immediately wake the screen
     * and start fingerprint enrollment on a specific finger slot without deleting other fingers.
     */
    public function triggerRemoteEnrollment(Devices $device, int $biometricId, int $fingerId = 6, ?string $name = null): bool
    {
        $resolvedName = $this->resolveEmployeeName($biometricId, $name);

        // 1. Ensure user profile exists on device without deleting existing fingers
        $bio = Biometrics::where('biometric_id', $biometricId)->first();
        $privilege = ($bio && ((int) $bio->privilege === 1 || (int) $bio->privilege === 14)) ? 14 : 0;

        $this->setUserInfoWithoutDelete($device, (string) $biometricId, $resolvedName, $privilege);

        if (app()->runningUnitTests()) {
            return false;
        }

        // 2. Send low-level UDP CMD_STARTENROLL (61)
        $ip = (string) ($device->ip_address ?? '');
        $port = (int) ($device->udp_port ?: 4370);
        if ($ip === '' || $ip === '0.0.0.0' || $ip === '127.0.0.1' || !function_exists('socket_create')) {
            return false;
        }

        try {
            $sock = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
            if (!$sock) {
                return false;
            }
            socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 3, 'usec' => 0]);
            socket_set_option($sock, SOL_SOCKET, SO_SNDTIMEO, ['sec' => 3, 'usec' => 0]);

            // CMD_CONNECT = 1000
            $buf = $this->createZkHeader(1000, 0, 0, 65534, '');
            @socket_sendto($sock, $buf, strlen($buf), 0, $ip, $port);

            $dataRecv = '';
            $from = '';
            $portRecv = 0;
            @socket_recvfrom($sock, $dataRecv, 1024, 0, $from, $portRecv);

            if (strlen($dataRecv) >= 8) {
                $u = unpack('H2h1/H2h2/H2h3/H2h4/H2h5/H2h6/H2h7/H2h8', substr($dataRecv, 0, 8));
                $sessionId = hexdec($u['h6'] . $u['h5']);
                $replyId = hexdec($u['h8'] . $u['h7']);

                // CMD_DISABLEDEVICE = 1003
                $bufDisable = $this->createZkHeader(1003, 0, $sessionId, $replyId, '');
                @socket_sendto($sock, $bufDisable, strlen($bufDisable), 0, $ip, $port);
                @socket_recvfrom($sock, $dataRecv, 1024, 0, $from, $portRecv);
                if (strlen($dataRecv) >= 8) {
                    $u = unpack('H2h1/H2h2/H2h3/H2h4/H2h5/H2h6/H2h7/H2h8', substr($dataRecv, 0, 8));
                    $replyId = hexdec($u['h8'] . $u['h7']);
                }

                // CMD_STARTENROLL = 61 (24-byte PIN + 2-byte little-endian FingerID)
                $payload = pack('a24v', (string) $biometricId, $fingerId);
                $bufEnroll = $this->createZkHeader(61, 0, $sessionId, $replyId, $payload);
                @socket_sendto($sock, $bufEnroll, strlen($bufEnroll), 0, $ip, $port);
                @socket_recvfrom($sock, $dataRecv, 1024, 0, $from, $portRecv);

                // Leave device session open (do not send CMD_EXIT) so enrollment UI remains active
                socket_close($sock);

                return true;
            }

            socket_close($sock);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->warning("BiometricDeviceControlService::triggerRemoteEnrollment failed for {$ip}: {$e->getMessage()}");
        }

        return false;
    }

    /**
     * Pull fingerprint templates for a biometric_id from a device via fast single-call SOAP
     * + TAD-PHP fallback, and merge them into the biometrics table.
     */
    public function pullUserTemplatesFromDevice(Devices $device, int $biometricId): bool
    {
        $pulledTemplates = [];
        $candidatePins = [$biometricId];
        $deviceIsAdmin = false;

        // 1. Fast single-request raw SOAP /iWsService GetUserTemplate (fetches all 10 fingers in 1 call)
        if (!app()->runningUnitTests() && class_exists(\SoapClient::class)) {
            $ip = (string) ($device->ip_address ?? '');
            $comKey = (int) ($device->com_key ?? 0);
            $soapPort = (int) ($device->soap_port ?: 80);

            if ($ip !== '' && $ip !== '0.0.0.0' && $ip !== '127.0.0.1') {
                try {
                    $soapClient = new \SoapClient(null, [
                        'location' => "http://{$ip}:{$soapPort}/iWsService",
                        'uri' => 'http://www.zksoftware/Service/message/',
                        'connection_timeout' => 2,
                        'exceptions' => true,
                    ]);

                    $xml = "<GetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$biometricId}</PIN></Arg></GetUserTemplate>";
                    $resp = $soapClient->__doRequest($xml, "http://{$ip}:{$soapPort}/iWsService", '', SOAP_1_1);

                    if (!empty($resp) && preg_match_all('/<FingerID>(\d+)<\/FingerID>.*?<(?:Size>(\d+)<\/Size>.*?)?<(?:Template|TMP)>(.*?)<\/(?:Template|TMP)>/s', $resp, $matches, PREG_SET_ORDER)) {
                        foreach ($matches as $m) {
                            $actualFid = (string) $m[1];
                            $template = trim($m[3]);
                            if ($template !== '') {
                                $size = !empty($m[2]) ? (string) $m[2] : (string) strlen($template);
                                $pulledTemplates[$actualFid] = [
                                    'Finger_ID' => $actualFid,
                                    'Size' => $size,
                                    'Valid' => '1',
                                    'Template' => $template,
                                ];
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::channel('device_logs')->debug("BiometricDeviceControlService::pullUserTemplatesFromDevice fast SOAP skipped for {$ip}: {$e->getMessage()}");
                }
            }
        }

        // 2. Fallback to TAD-PHP (resolves PIN/PIN2 mismatch + privilege + per-finger query)
        if (empty($pulledTemplates)) {
            $tad = $this->connectTad($device);
            if ($tad) {
                try {
                    try {
                        $userInfoRes = $tad->get_user_info(['pin' => (string) $biometricId]);
                        if (is_object($userInfoRes) && method_exists($userInfoRes, 'to_array')) {
                            $uArr = $userInfoRes->to_array();
                            if (!empty($uArr['Row'])) {
                                $uRow = isset($uArr['Row'][0]) ? $uArr['Row'][0] : $uArr['Row'];
                                $devPin1 = isset($uRow['PIN']) ? (int) $uRow['PIN'] : null;
                                $devPin2 = isset($uRow['PIN2']) ? (int) $uRow['PIN2'] : null;
                                $candidatePins = array_values(array_unique(array_filter([$biometricId, $devPin1, $devPin2])));
                                $devPri = (string) ($uRow['Privilege'] ?? '0');
                                if ($devPri === '14' || $devPri === '1') {
                                    $deviceIsAdmin = true;
                                }
                            }
                        } else {
                            $uXml = @simplexml_load_string((string) $userInfoRes);
                            if ($uXml && isset($uXml->Row)) {
                                foreach ($uXml->Row as $r) {
                                    $devPin1 = isset($r->PIN) ? (int) $r->PIN : null;
                                    $devPin2 = isset($r->PIN2) ? (int) $r->PIN2 : null;
                                    $candidatePins = array_values(array_unique(array_filter([$biometricId, $devPin1, $devPin2])));
                                    $devPri = (string) ($r->Privilege ?? '0');
                                    if ($devPri === '14' || $devPri === '1') {
                                        $deviceIsAdmin = true;
                                    }
                                }
                            }
                        }
                    } catch (\Throwable) {
                    }

                    foreach ($candidatePins as $cPin) {
                        for ($fid = 0; $fid <= 9; $fid++) {
                            try {
                                $userTemp = $tad->get_user_template(['pin' => $cPin, 'finger_id' => $fid]);

                                if (is_object($userTemp) && method_exists($userTemp, 'to_array')) {
                                    $tArr = $userTemp->to_array();
                                    if (!empty($tArr['Row'])) {
                                        $rows = isset($tArr['Row'][0]) ? $tArr['Row'] : [$tArr['Row']];
                                        foreach ($rows as $r) {
                                            $template = $r['Template'] ?? $r['TMP'] ?? null;
                                            if (!empty($template)) {
                                                $actualFid = (string) ($r['FingerID'] ?? $r['Finger_ID'] ?? $r['FID'] ?? $fid);
                                                $pulledTemplates[$actualFid] = [
                                                    'Finger_ID' => $actualFid,
                                                    'Size' => (string) ($r['Size'] ?? strlen($template)),
                                                    'Valid' => (string) ($r['Valid'] ?? '1'),
                                                    'Template' => (string) $template,
                                                ];
                                            }
                                        }
                                        continue;
                                    }
                                }

                                $utemp = @simplexml_load_string((string) $userTemp);
                                if ($utemp && isset($utemp->Row)) {
                                    foreach ($utemp->Row as $userCred) {
                                        $template = (string) ($userCred->Template ?? $userCred->TMP ?? '');
                                        if ($template !== '') {
                                            $actualFid = (string) ($userCred->FingerID ?? $userCred->Finger_ID ?? $fid);
                                            $pulledTemplates[$actualFid] = [
                                                'Finger_ID' => $actualFid,
                                                'Size' => (string) ($userCred->Size ?? strlen($template)),
                                                'Valid' => (string) ($userCred->Valid ?? '1'),
                                                'Template' => $template,
                                            ];
                                        }
                                    }
                                }
                            } catch (\Throwable) {
                            }
                        }

                        if (!empty($pulledTemplates)) {
                            break;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::channel('device_logs')->warning("BiometricDeviceControlService::pullUserTemplatesFromDevice TAD error: {$e->getMessage()}");
                }
            }
        }

        $pulledList = array_values($pulledTemplates);
        if (empty($pulledList)) {
            return false;
        }

        // 4. Merge into biometrics table
        $existingRecord = Biometrics::where('biometric_id', $biometricId)->first();
        if ($existingRecord) {
            $existingTemplates = $this->decodeTemplates($existingRecord->biometric);
            $templateMap = [];
            foreach ($existingTemplates as $tmpl) {
                $fid = $tmpl['Finger_ID'] ?? $tmpl['FID'] ?? null;
                if ($fid !== null) {
                    $templateMap[(string) $fid] = $tmpl;
                }
            }

            foreach ($pulledList as $newTmpl) {
                if (isset($newTmpl['Finger_ID']) && !empty($newTmpl['Template'])) {
                    $templateMap[(string) $newTmpl['Finger_ID']] = $newTmpl;
                }
            }

            $updatePayload = [
                'biometric' => json_encode(array_values($templateMap)),
            ];
            if ($deviceIsAdmin) {
                $updatePayload['privilege'] = 1;
            }

            $existingRecord->update($updatePayload);
        } else {
            Biometrics::create([
                'biometric_id' => $biometricId,
                'name' => $this->resolveEmployeeName($biometricId),
                'privilege' => $deviceIsAdmin ? 1 : 0,
                'biometric' => json_encode($pulledList),
            ]);
        }

        return true;
    }

    /**
     * Push a user's profile and algorithm-compatible fingerprint templates to a specific device via raw SOAP.
     * Uses setUserInfoWithoutDelete (explicit PIN + PIN2, Group=1, TZ1=1, RefreshDB) instead of TAD set_user_info,
     * which deletes the user and omits <PIN>, causing internal PIN / TZ1=0 "Invalid time period" errors.
     */
    public function pushUserToDeviceDirect(Devices $device, Biometrics $bio): bool
    {
        if (app()->runningUnitTests()) {
            return false;
        }

        if (method_exists($device, 'canReceiveSync') && !$device->canReceiveSync()) {
            return false;
        }

        // Resolve device-appropriate PIN (HRBLIZ devices strictly require hrbliz_biometric_id)
        if ((bool) ($device->is_hrbliz ?? false)) {
            if (empty($bio->hrbliz_biometric_id)) {
                return false;
            }
            $targetPin = (string) $bio->hrbliz_biometric_id;
        } else {
            $targetPin = (string) $bio->biometric_id;
        }

        $ip = (string) ($device->ip_address ?? '');
        $comKey = (int) ($device->com_key ?? 0);
        $soapPort = (int) ($device->soap_port ?: 80);

        if ($ip === '' || $ip === '0.0.0.0' || $ip === '127.0.0.1' || !class_exists(\SoapClient::class)) {
            return false;
        }

        try {
            $devicePri = ((int) $bio->privilege === 1 || (int) $bio->privilege === 14) ? 14 : 0;
            $name = $bio->name ?: $targetPin;

            // 1. Provision/update user with explicit PIN=PIN2, Group=1, TZ1=1, Card=0 + RefreshDB (without DeleteUser)
            $added = $this->setUserInfoWithoutDelete($device, $targetPin, $name, $devicePri);
            if (!$added) {
                return false;
            }

            // 2. Push algorithm-compatible fingerprint templates for this device
            $targetAlgo = method_exists($device, 'getFingerprintAlgorithm') ? $device->getFingerprintAlgorithm() : null;
            $templates = ($targetAlgo && method_exists($bio, 'getTemplatesForAlgorithm'))
                ? $bio->getTemplatesForAlgorithm($targetAlgo)
                : $this->decodeTemplates($bio->biometric);

            if (!empty($templates)) {
                $location = "http://{$ip}:{$soapPort}/iWsService";
                $soapClient = new \SoapClient(null, [
                    'location' => $location,
                    'uri' => 'http://www.zksoftware/Service/message/',
                    'connection_timeout' => 2,
                    'exceptions' => true,
                ]);

                // Resolve internal PIN so <SetUserTemplate> attaches to the exact user record updated above
                $templatePin = $targetPin;
                try {
                    $lookupXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                        . "<GetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$targetPin}</PIN></Arg></GetUserInfo>";
                    $lookupResp = (string) $soapClient->__doRequest($lookupXml, $location, '', SOAP_1_1);
                    if (preg_match('/<PIN>(\d+)<\/PIN>/', $lookupResp, $pinMatch) && (int) $pinMatch[1] > 0) {
                        $templatePin = $pinMatch[1];
                    }
                } catch (\Throwable) {
                }

                $pushedAnyTemplate = false;
                foreach ($templates as $row) {
                    $fid = $row['Finger_ID'] ?? $row['FID'] ?? null;
                    $template = $row['Template'] ?? $row['TMP'] ?? null;
                    if ($fid !== null && !empty($template)) {
                        $size = $row['Size'] ?? strlen($template);
                        $valid = $row['Valid'] ?? '1';
                        $tmplXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                            . "<SetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg>"
                            . "<PIN>{$templatePin}</PIN>"
                            . "<FingerID>{$fid}</FingerID>"
                            . "<Size>{$size}</Size>"
                            . "<Valid>{$valid}</Valid>"
                            . "<Template>{$template}</Template>"
                            . "</Arg></SetUserTemplate>";
                        $soapClient->__doRequest($tmplXml, $location, '', SOAP_1_1);
                        $pushedAnyTemplate = true;
                    }
                }

                // 3. Re-enforce Group=1, TZ1=0, TZ2=1 + RefreshDB after template upload so live verification never says Invalid time period
                if ($pushedAnyTemplate) {
                    $this->setUserInfoWithoutDelete($device, $targetPin, $name, $devicePri);
                }
            }

            return true;
        } catch (\Throwable $e) {
            Log::channel('device_logs')->warning("BiometricDeviceControlService::pushUserToDeviceDirect failed for {$device->ip_address}: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Delete a user completely from a specific device via TAD-PHP.
     */
    public function deleteUserFromDeviceDirect(Devices $device, int $biometricId): bool
    {
        $tad = $this->connectTad($device);
        if (!$tad) {
            return false;
        }

        try {
            $tad->delete_user(['pin' => $biometricId]);

            return true;
        } catch (\Throwable $e) {
            Log::channel('device_logs')->warning("BiometricDeviceControlService::deleteUserFromDeviceDirect failed: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Delete a single finger template from a specific device.
     * Note: ZKTeco SOAP <DeleteTemplate> wipes ALL fingers for a PIN and TADSoap has no
     * per-finger delete command, so single-finger deletion is dispatched safely via ADMS
     * (DATA DELETE FINGERTMP) rather than calling an unsupported TAD method.
     */
    public function deleteFingerprintTemplateDirect(Devices $device, int $biometricId, int $fingerId): bool
    {
        if (method_exists($device, 'canReceiveSync') && !$device->canReceiveSync()) {
            return false;
        }

        $sn = trim((string) ($device->serial_number ?? ''));
        if ($sn === '' || $sn === 'Fail!') {
            return false;
        }

        $targetPin = $biometricId;
        if ((bool) ($device->is_hrbliz ?? false)) {
            $bio = Biometrics::where('biometric_id', $biometricId)->first();
            if (!$bio || empty($bio->hrbliz_biometric_id)) {
                return false;
            }
            $targetPin = (int) $bio->hrbliz_biometric_id;
        }

        $this->queueAdmsCommand($sn, "DATA DELETE FINGERTMP\tPIN={$targetPin}\tFID={$fingerId}");

        return true;
    }

    /**
     * Queue a direct ADMS command for a specific device serial number.
     */
    public function queueAdmsCommand(string $deviceSn, string $command): void
    {
        if ($deviceSn !== '') {
            $this->commandService->queueCommand($deviceSn, $command);
        }
    }

    /**
     * Broadcast user and templates to all eligible devices via ADMS queue.
     */
    public function syncUserAndTemplatesViaAdms(int $biometricId): int
    {
        return $this->syncService->syncUserAndTemplatesToAll(null, $biometricId);
    }

    /**
     * Broadcast user deletion to all eligible devices via ADMS queue.
     */
    public function deleteUserViaAdms(int $biometricId, ?Biometrics $bio = null): int
    {
        return $this->syncService->deleteUserFromAll(null, (string) $biometricId, $bio);
    }

    /**
     * Broadcast single fingerprint deletion to all eligible devices via ADMS queue.
     */
    public function deleteFingerprintViaAdms(int $biometricId, int $fingerId): int
    {
        return $this->syncService->deleteFingerprintFromAll(null, $biometricId, $fingerId);
    }

    /**
     * Safely decode a biometric templates JSON payload into a normalized array.
     */
    public function decodeTemplates(mixed $raw): array
    {
        if (empty($raw) || $raw === 'NOT_YET_REGISTERED') {
            return [];
        }

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Resolve employee name from Biometrics or EmployeeProfile.
     */
    public function resolveEmployeeName(int $biometricId, ?string $preferredName = null): string
    {
        if (!empty($preferredName)) {
            return trim($preferredName);
        }

        $bio = Biometrics::where('biometric_id', $biometricId)->first();
        if ($bio && !empty($bio->name)) {
            return trim((string) $bio->name);
        }

        try {
            $emp = EmployeeProfile::with('personalInformation')->where('biometric_id', $biometricId)->first();
            if ($emp && $emp->personalInformation) {
                $pi = $emp->personalInformation;
                $full = trim(($pi->first_name ?? '') . ' ' . ($pi->last_name ?? ''));
                if ($full !== '') {
                    return $full;
                }
            }
        } catch (\Throwable) {
        }

        return (string) $biometricId;
    }

    private function createZkChkSum(array $p): string
    {
        $l = count($p);
        $chksum = 0;
        $i = $l;
        $j = 1;
        while ($i > 1) {
            $u = unpack('S', pack('C2', $p['c' . $j], $p['c' . ($j + 1)]));
            $chksum += $u[1];
            if ($chksum > 65535) {
                $chksum -= 65535;
            }
            $i -= 2;
            $j += 2;
        }
        if ($i) {
            $chksum += $p['c' . (string) count($p)];
        }
        while ($chksum > 65535) {
            $chksum -= 65535;
        }
        $chksum = $chksum > 0 ? -$chksum : abs($chksum);
        $chksum -= 1;
        while ($chksum < 0) {
            $chksum += 65535;
        }

        return pack('S', $chksum);
    }

    private function createZkHeader(int $command, int $chksum, int $sessionId, int $replyId, string $commandString = ''): string
    {
        $buf = pack('SSSS', $command, $chksum, $sessionId, $replyId) . $commandString;
        $bufArray = unpack('C' . (8 + strlen($commandString)) . 'c', $buf);
        $u = unpack('S', $this->createZkChkSum($bufArray));
        $chksum = $u[1];
        $replyId += 1;
        if ($replyId >= 65535) {
            $replyId -= 65535;
        }

        return pack('SSSS', $command, $chksum, $sessionId, $replyId) . $commandString;
    }
}
