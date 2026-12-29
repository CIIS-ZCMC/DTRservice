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
     * Set user info on a device via raw SOAP <SetUserInfo> WITHOUT calling <DeleteUser>,
     * then enforce the unmasked binary TUser.Group = 0x01 & TUser.TimeZones = 0/0/0/0 over UDP.
     *
     * Hardware-verified against ZKTeco uFace202 Plus (ZMM720_TFT) and uFace800 (ZMM220_TFT):
     *   - SOAP <SetUserInfo> with <TZ1>0</TZ1><TZ2>0</TZ2><TZ3>0</TZ3> sets bit 7 of TUser.Group
     *     (USERGRP = 0x81 = 129), which causes "Invalid time period" while SOAP <GetUserInfo> masks
     *     bit 7 (0x81 & 0x7F = 1) and falsely reports <Group>1</Group>!
     *   - Sending <TZ1>0</TZ1><TZ2>1</TZ2><TZ3>0</TZ3> in SOAP followed by UDP CMD_USERGRP_WRQ (22)
     *     Group=0x01 + CMD_USERTZ_WRQ (24) [0,0,0,0] + CMD_REFRESHDATA (1013) + SOAP <RefreshDB>
     *     guarantees USERGRP = 0x01 (clears bit 7) and USERTZ = 0000000000000000 immediately.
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
            $safeName = mb_substr(trim($name), 0, 24, 'UTF-8');
            $escapedName = htmlspecialchars($safeName, ENT_XML1 | ENT_QUOTES, 'UTF-8');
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
            $foundExistingInternal = false;
            try {
                $lookupXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                    . "<GetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$pin}</PIN></Arg></GetUserInfo>";
                $lookupResp = (string) $soapClient->__doRequest($lookupXml, $location, '', SOAP_1_1);
                if (preg_match('/<PIN>(\d+)<\/PIN>/', $lookupResp, $pinMatch) && (int) $pinMatch[1] > 0) {
                    $internalPin = $pinMatch[1];
                    $foundExistingInternal = true;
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
                // If user was newly created, resolve their newly assigned internal <PIN> for binary UDP Group/TZ write
                if (!$foundExistingInternal) {
                    try {
                        $postLookupXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                            . "<GetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$pin}</PIN></Arg></GetUserInfo>";
                        $postLookupResp = (string) $soapClient->__doRequest($postLookupXml, $location, '', SOAP_1_1);
                        if (preg_match('/<PIN>(\d+)<\/PIN>/', $postLookupResp, $pinMatch) && (int) $pinMatch[1] > 0) {
                            $internalPin = $pinMatch[1];
                        }
                    } catch (\Throwable) {
                    }
                }

                // Directly clear bit 7 (0x80) on TUser.Group via authenticated UDP (USERGRP = 0x01, USERTZ = 0/0/0/0)
                if ((int) $internalPin > 0) {
                    $this->setUserGroupAndTzViaUdp($device, (int) $internalPin, 1);
                }

                // Flush device user/access-control DB in RAM so Group=0x01 & TZ=0/0/0 apply immediately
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
     * Read the unmasked binary TUser.Group byte via authenticated UDP CMD_USERGRP_RRQ (21).
     * Needed because SOAP <GetUserInfo> masks off bit 7 (0x81 & 0x7F = 1), hiding Grp=129 (0x81)
     * which causes "Invalid time period" on uFace202 Plus (ZMM720_TFT) terminals.
     */
    public function readUserGroupViaUdp(Devices|array $device, int $internalPin, int $timeout = 2): ?int
    {
        if (app()->runningUnitTests() || $internalPin <= 0 || !function_exists('socket_create')) {
            return null;
        }

        $ip = is_array($device) ? (string) ($device['ip_address'] ?? '') : (string) ($device->ip_address ?? '');
        $port = (int) (is_array($device) ? ($device['udp_port'] ?? 4370) : ($device->udp_port ?: 4370));
        $comKey = (int) (is_array($device) ? ($device['com_key'] ?? 0) : ($device->com_key ?? 0));

        if ($ip === '' || $ip === '0.0.0.0' || $ip === '127.0.0.1') {
            return null;
        }

        $sock = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if (!$sock) {
            return null;
        }

        try {
            $sec = max(1, $timeout);
            socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ['sec' => $sec, 'usec' => 0]);
            socket_set_option($sock, SOL_SOCKET, SO_SNDTIMEO, ['sec' => $sec, 'usec' => 0]);

            $conn = $this->zkUdpConnectAndAuth($sock, $ip, $port, $comKey);
            if ($conn === null) {
                return null;
            }

            $sessionId = $conn['session'];
            $replyId = $conn['reply'];

            // CMD_USERGRP_RRQ = 21
            $res = $this->zkUdpExchange($sock, $ip, $port, 21, $sessionId, $replyId, pack('V', $internalPin));
            $groupByte = null;
            if ($res !== null && $res['cmd'] === 2000 && strlen($res['data']) >= 1) {
                $groupByte = ord($res['data'][0]);
            }

            // CMD_EXIT = 1001
            $this->zkUdpExchange($sock, $ip, $port, 1001, $sessionId, $replyId);

            return $groupByte;
        } catch (\Throwable) {
            return null;
        } finally {
            @socket_close($sock);
        }
    }

    /**
     * Write the unmasked binary TUser.Group (0x01) and TUser.TimeZones ([0,0,0,0]) via authenticated UDP
     * CMD_USERGRP_WRQ (22) + CMD_USERTZ_WRQ (24) + CMD_REFRESHDATA (1013).
     * Clears bit 7 (0x80 -> Grp=129) that SOAP <SetUserInfo> can leave set on uFace202 Plus terminals.
     */
    public function setUserGroupAndTzViaUdp(Devices|array $device, int $internalPin, int $group = 1, int $timeout = 2): bool
    {
        if (app()->runningUnitTests() || $internalPin <= 0 || !function_exists('socket_create')) {
            return false;
        }

        $ip = is_array($device) ? (string) ($device['ip_address'] ?? '') : (string) ($device->ip_address ?? '');
        $port = (int) (is_array($device) ? ($device['udp_port'] ?? 4370) : ($device->udp_port ?: 4370));
        $comKey = (int) (is_array($device) ? ($device['com_key'] ?? 0) : ($device->com_key ?? 0));

        if ($ip === '' || $ip === '0.0.0.0' || $ip === '127.0.0.1') {
            return false;
        }

        $sock = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if (!$sock) {
            return false;
        }

        try {
            $sec = max(1, $timeout);
            socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ['sec' => $sec, 'usec' => 0]);
            socket_set_option($sock, SOL_SOCKET, SO_SNDTIMEO, ['sec' => $sec, 'usec' => 0]);

            $conn = $this->zkUdpConnectAndAuth($sock, $ip, $port, $comKey);
            if ($conn === null) {
                return false;
            }

            $sessionId = $conn['session'];
            $replyId = $conn['reply'];

            // CMD_USERGRP_WRQ = 22 (4-byte internal PIN + 4-byte Group ID = 1, clears bit 7 0x80)
            $grpRes = $this->zkUdpExchange($sock, $ip, $port, 22, $sessionId, $replyId, pack('VV', $internalPin, $group));
            // CMD_USERTZ_WRQ = 24 (4-byte internal PIN + 4 x uint16 TimeZones = [0,0,0,0] -> inherit Group 1 24/7)
            $tzRes = $this->zkUdpExchange($sock, $ip, $port, 24, $sessionId, $replyId, pack('Vvvvv', $internalPin, 0, 0, 0, 0));
            // CMD_REFRESHDATA = 1013
            $this->zkUdpExchange($sock, $ip, $port, 1013, $sessionId, $replyId);
            // CMD_EXIT = 1001
            $this->zkUdpExchange($sock, $ip, $port, 1001, $sessionId, $replyId);

            return ($grpRes !== null && $grpRes['cmd'] === 2000) || ($tzRes !== null && $tzRes['cmd'] === 2000);
        } catch (\Throwable $e) {
            Log::channel('device_logs')->warning("BiometricDeviceControlService::setUserGroupAndTzViaUdp failed for {$ip}: {$e->getMessage()}");

            return false;
        } finally {
            @socket_close($sock);
        }
    }

    /**
     * Establish an authenticated ZKTeco UDP session (CMD_CONNECT=1000 + optional CMD_AUTH=1102).
     *
     * @return array{session: int, reply: int}|null
     */
    private function zkUdpConnectAndAuth($sock, string $ip, int $port, int $comKey): ?array
    {
        $replyId = 0;
        $connRes = $this->zkUdpExchange($sock, $ip, $port, 1000, 0, $replyId);
        if ($connRes === null) {
            return null;
        }

        $sessionId = $connRes['session'];

        // CMD_ACK_UNAUTH = 2005 -> authenticate with com_key
        if ($connRes['cmd'] === 2005) {
            $authPayload = pack('V', $this->computeZkAuthKey($comKey, $sessionId));
            $authRes = $this->zkUdpExchange($sock, $ip, $port, 1102, $sessionId, $replyId, $authPayload);
            if ($authRes === null) {
                return null;
            }
        }

        return ['session' => $sessionId, 'reply' => $replyId];
    }

    /**
     * Send one ZKTeco UDP packet and parse its response header + payload.
     *
     * @return array{cmd: int, session: int, reply: int, data: string}|null
     */
    private function zkUdpExchange($sock, string $ip, int $port, int $cmd, int $sessionId, int &$replyId, string $data = ''): ?array
    {
        $pkt = $this->buildZkUdpPacket($cmd, $sessionId, $replyId, $data);
        if (@socket_sendto($sock, $pkt, strlen($pkt), 0, $ip, $port) === false) {
            return null;
        }

        $resp = '';
        $from = '';
        $fromPort = 0;
        $bytes = @socket_recvfrom($sock, $resp, 4096, 0, $from, $fromPort);
        if ($bytes === false || strlen($resp) < 8) {
            return null;
        }

        $hdr = unpack('vcmd/vchk/vsid/vrid', substr($resp, 0, 8));
        $replyId = ($hdr['rid'] + 1) & 0xFFFF;

        return [
            'cmd' => (int) $hdr['cmd'],
            'session' => (int) $hdr['sid'],
            'reply' => (int) $hdr['rid'],
            'data' => substr($resp, 8),
        ];
    }

    private function buildZkUdpPacket(int $cmd, int $sessionId, int $replyId, string $data = ''): string
    {
        $raw = pack('vvvv', $cmd, 0, $sessionId, $replyId) . $data;
        $len = strlen($raw);
        $sum = 0;
        for ($i = 0; $i + 1 < $len; $i += 2) {
            $sum += unpack('v', substr($raw, $i, 2))[1];
            if ($sum > 65535) {
                $sum -= 65535;
            }
        }
        if ($len % 2 === 1) {
            $sum += ord($raw[$len - 1]);
            if ($sum > 65535) {
                $sum -= 65535;
            }
        }
        $chk = (~$sum) & 0xFFFF;

        return pack('vvvv', $cmd, $chk, $sessionId, $replyId) . $data;
    }

    private function computeZkAuthKey(int $key, int $sessionId, int $ticks = 50): int
    {
        $k = 0;
        for ($i = 0; $i < 32; $i++) {
            $k = (($k << 1) | (($key >> $i) & 1)) & 0xFFFFFFFF;
        }
        $k = ($k + $sessionId) & 0xFFFFFFFF;
        $k = unpack('V', pack('N', $k))[1];
        $k ^= 0x5A4B534F; // "ZKSO"
        $k = ((($k & 0xFFFF) << 16) | (($k >> 16) & 0xFFFF)) & 0xFFFFFFFF;
        $b = $ticks & 0xFF;

        return ((($k >> 24) & 0xFF ^ $b) << 24)
            | ($b << 16)
            | ((($k >> 8) & 0xFF ^ $b) << 8)
            | (($k & 0xFF) ^ $b);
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

        // Resolve device-appropriate PIN:
        // is_hrbliz = 1 -> strictly hrbliz_biometric_id (skip if missing); is_hrbliz = 0 -> default biometric_id
        $resolvedPin = $device->resolveSyncPinFor($bio);
        if ($resolvedPin === null) {
            return false;
        }
        $targetPin = (string) $resolvedPin;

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

                $pushedAnyTemplate = false;
                foreach ($templates as $row) {
                    $fid = $row['Finger_ID'] ?? $row['FID'] ?? null;
                    $template = $row['Template'] ?? $row['TMP'] ?? null;
                    if ($fid !== null && !empty($template)) {
                        $size = $row['Size'] ?? strlen($template);
                        $valid = $row['Valid'] ?? '1';
                        // ZKTeco SOAP GetUserTemplate/SetUserTemplate expects badge PIN (PIN2), not internal auto-increment PIN
                        $tmplXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                            . "<SetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg>"
                            . "<PIN>{$targetPin}</PIN>"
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

        $bio = $device->isHrblizTerminal()
            ? Biometrics::where('biometric_id', $biometricId)->first()
            : null;
        $targetPin = $device->resolveSyncPinFor($bio, $biometricId);
        if ($targetPin === null) {
            return false;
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
     * Direct PHP implementation of `biometrics:check-device <PIN> --all-devices --fix --force`.
     * Used directly by Pull & Save Template without CLI/Artisan overhead:
     *   1. Queues ADMS `DATA USER` (`Grp=1`, `TZ=0000000000000000`) + `DATA UPDATE FINGERTMP`
     *      to all eligible receiver devices (including offline devices so they catch up on reconnect).
     *   2. Probes all eligible devices in parallel via `curl_multi` (~2s total regardless of offline count).
     *   3. On every online terminal:
     *      - Enforces 24/7 access via direct SOAP `SetUserInfo` (`Group=1, TZ1=0, TZ2=1, TZ3=0` + `RefreshDB`)
     *      - Immediately pushes any missing fingerprint slots via SOAP `SetUserTemplate` (badge PIN / PIN2)
     *        and re-enforces `SetUserInfo` + `RefreshDB`
     *      - Queues ADMS `DATA DELETE FINGERTMP` for any ghost slots not present in DB
     *
     * @return array{online_devices: int, fixed_devices: int, pushed_templates: int, cleaned_ghosts: int, adms_queued: int}
     */
    public function enforceAndSyncUserAcrossAllDevices(int $biometricId, int $timeout = 2): array
    {
        $stats = [
            'online_devices' => 0,
            'fixed_devices' => 0,
            'pushed_templates' => 0,
            'cleaned_ghosts' => 0,
            'adms_queued' => 0,
        ];

        $bio = Biometrics::where('biometric_id', $biometricId)->first();
        if (!$bio) {
            return $stats;
        }

        $devices = Devices::where(function ($q) {
                $q->where('is_active', 1)->orWhere('is_registration', 1);
            })
            ->whereNotNull('serial_number')
            ->where('serial_number', '!=', '')
            ->where('serial_number', '!=', 'Fail!')
            ->orderByDesc('is_registration')
            ->get()
            ->unique(fn (Devices $d) => !empty($d->ip_address) && $d->ip_address !== '0.0.0.0' ? $d->ip_address : $d->serial_number);

        if ($devices->isEmpty()) {
            return $stats;
        }

        $name = $bio->name ?: $this->resolveEmployeeName($biometricId);
        $devicePri = ((int) $bio->privilege === 1 || (int) $bio->privilege === 14) ? 14 : 0;

        // 1. Resolve eligible receiver devices & queue ADMS (Grp=1, TZ=0000000000000000 + templates)
        $targets = [];
        foreach ($devices as $dev) {
            if (method_exists($dev, 'canReceiveSync') && !$dev->canReceiveSync()) {
                continue;
            }

            $targetPin = $dev->resolveSyncPinFor($bio);
            if ($targetPin === null) {
                continue;
            }

            $stats['adms_queued'] += $this->syncService->syncUserAndTemplatesToDevice($dev->serial_number, $bio, false);

            $ip = (string) ($dev->ip_address ?? '');
            if ($ip !== '' && $ip !== '0.0.0.0' && $ip !== '127.0.0.1') {
                $targets[] = [
                    'device' => $dev,
                    'target_pin' => $targetPin,
                ];
            }
        }

        // Skip live LAN SOAP/curl_multi inspection during unit tests
        if (app()->runningUnitTests() || empty($targets) || !function_exists('curl_multi_init')) {
            return $stats;
        }

        $timeout = max(1, $timeout);

        // 2. Parallel reachability probe across all eligible terminals
        $probeRequests = [];
        foreach ($targets as $idx => $entry) {
            $dev = $entry['device'];
            $soapPort = (int) ($dev->soap_port ?: 80);
            $probeRequests[$idx] = [
                'url' => "http://{$dev->ip_address}:{$soapPort}/",
                'method' => 'GET',
                'timeout' => $timeout,
            ];
        }

        $probeResults = $this->executeCurlMultiBatch($probeRequests);
        $onlineIndices = [];
        foreach ($probeResults as $idx => $res) {
            if (!empty($res['body'])) {
                $onlineIndices[] = $idx;
            }
        }

        $stats['online_devices'] = count($onlineIndices);
        if (empty($onlineIndices)) {
            return $stats;
        }

        // 3. Parallel GetUserInfo + GetUserTemplate on all online terminals
        $userRequests = [];
        $tmplRequests = [];
        foreach ($onlineIndices as $idx) {
            $dev = $targets[$idx]['device'];
            $targetPin = $targets[$idx]['target_pin'];
            $comKey = (int) ($dev->com_key ?? 0);

            $userRequests[$idx] = $this->buildSoapMultiRequest(
                $dev,
                "<GetUserInfo><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$targetPin}</PIN></Arg></GetUserInfo>",
                $timeout
            );
            $tmplRequests[$idx] = $this->buildSoapMultiRequest(
                $dev,
                "<GetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg><PIN>{$targetPin}</PIN></Arg></GetUserTemplate>",
                $timeout
            );
        }

        $userResults = $this->executeCurlMultiBatch($userRequests);
        $tmplResults = $this->executeCurlMultiBatch($tmplRequests);

        // 4. Apply the exact --fix logic on each online terminal
        foreach ($onlineIndices as $idx) {
            $dev = $targets[$idx]['device'];
            $targetPin = $targets[$idx]['target_pin'];
            $comKey = (int) ($dev->com_key ?? 0);
            $soapPort = (int) ($dev->soap_port ?: 80);
            $location = "http://{$dev->ip_address}:{$soapPort}/iWsService";

            $uBody = $userResults[$idx]['body'] ?? '';
            $userExists = (bool) preg_match('/<Row>.*?<\/Row>/s', $uBody);

            $group = 1;
            $tz1 = 0;
            $tz2 = 0;
            $devicePin1 = null;
            if ($userExists) {
                if (preg_match('/<PIN>(\d+)<\/PIN>/', $uBody, $m)) {
                    $devicePin1 = (int) $m[1];
                }
                if (preg_match('/<Group>(-?\d+)<\/Group>/', $uBody, $m)) {
                    $group = (int) $m[1];
                }
                if (preg_match('/<TZ1>(-?\d+)<\/TZ1>/', $uBody, $m)) {
                    $tz1 = (int) $m[1];
                }
                if (preg_match('/<TZ2>(-?\d+)<\/TZ2>/', $uBody, $m)) {
                    $tz2 = (int) $m[1];
                }
            }

            if ($userExists && $group === 1 && $devicePin1 !== null && $devicePin1 > 0) {
                // SOAP <GetUserInfo> masks bit 7 (0x81 & 0x7F = 1), so verify unmasked binary USERGRP over UDP
                $rawUdpGroup = $this->readUserGroupViaUdp($dev, $devicePin1, 1);
                if ($rawUdpGroup !== null && $rawUdpGroup !== 1) {
                    $group = $rawUdpGroup;
                }
            }

            $isTimezoneValid = $userExists && BiometricSyncService::isValidSoapTimeZones($group, $tz1, $tz2);

            // Parse currently enrolled finger slots on the physical device
            $devFids = [];
            $tBody = $tmplResults[$idx]['body'] ?? '';
            if ($tBody !== '' && preg_match_all('/<FingerID>(\d+)<\/FingerID>.*?<(?:Template|TMP)>(.*?)<\/(?:Template|TMP)>/s', $tBody, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    if (trim($m[2]) !== '') {
                        $devFids[(int) $m[1]] = true;
                    }
                }
            }

            // Resolve algorithm-compatible templates from DB for this terminal
            $devAlgo = method_exists($dev, 'getFingerprintAlgorithm') ? $dev->getFingerprintAlgorithm() : null;
            $dbTemplates = ($devAlgo && method_exists($bio, 'getTemplatesForAlgorithm'))
                ? $bio->getTemplatesForAlgorithm($devAlgo)
                : $this->decodeTemplates($bio->biometric);

            $templatesByFid = [];
            foreach ($dbTemplates as $t) {
                $fid = $t['Finger_ID'] ?? $t['FID'] ?? null;
                $tmp = $t['Template'] ?? $t['TMP'] ?? null;
                if ($fid !== null && !empty($tmp)) {
                    $templatesByFid[(int) $fid] = $t;
                }
            }

            $dbFidKeys = array_keys($templatesByFid);
            $devFidKeys = array_keys($devFids);
            $missingFids = array_values(array_diff($dbFidKeys, $devFidKeys));
            $ghostFids = array_values(array_diff($devFidKeys, $dbFidKeys));

            $needsSoapFix = !$userExists || !$isTimezoneValid || !empty($missingFids) || (bool) ($dev->is_registration ?? false);

            if ($needsSoapFix) {
                // Step 4a: Immediately enforce Group=1, TZ1=0, TZ2=1, TZ3=0 + RefreshDB (without DeleteUser)
                $this->setUserInfoWithoutDelete($dev, (string) $targetPin, $name, $devicePri);
                $stats['fixed_devices']++;

                // Step 4b: Immediately push missing fingerprint slots via raw SOAP SetUserTemplate (badge PIN / PIN2)
                if (!empty($missingFids) && class_exists(\SoapClient::class)) {
                    try {
                        $soapClient = new \SoapClient(null, [
                            'location' => $location,
                            'uri' => 'http://www.zksoftware/Service/message/',
                            'connection_timeout' => $timeout,
                            'exceptions' => true,
                        ]);

                        $pushedAny = false;
                        foreach ($missingFids as $mfid) {
                            $t = $templatesByFid[$mfid] ?? null;
                            if (!$t) {
                                continue;
                            }
                            $tmp = $t['Template'] ?? $t['TMP'] ?? '';
                            $size = $t['Size'] ?? strlen($tmp);
                            $valid = $t['Valid'] ?? '1';

                            $tmplXml = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
                                . "<SetUserTemplate><ArgComKey>{$comKey}</ArgComKey><Arg>"
                                . "<PIN>{$targetPin}</PIN>"
                                . "<FingerID>{$mfid}</FingerID>"
                                . "<Size>{$size}</Size>"
                                . "<Valid>{$valid}</Valid>"
                                . "<Template>{$tmp}</Template>"
                                . "</Arg></SetUserTemplate>";
                            $soapClient->__doRequest($tmplXml, $location, '', SOAP_1_1);
                            $pushedAny = true;
                            $stats['pushed_templates']++;
                        }

                        // Step 4c: Re-enforce Group=1, TZ1=0, TZ2=1, TZ3=0 + RefreshDB after template upload
                        if ($pushedAny) {
                            $this->setUserInfoWithoutDelete($dev, (string) $targetPin, $name, $devicePri);
                        }
                    } catch (\Throwable $e) {
                        Log::channel('device_logs')->warning("enforceAndSyncUserAcrossAllDevices SOAP template push failed for {$dev->ip_address}: {$e->getMessage()}");
                    }
                }
            }

            // Step 4d: Queue ADMS deletion for any ghost fingerprint slots
            if (!empty($ghostFids)) {
                $candPins = array_values(array_unique(array_filter([$targetPin, $devicePin1])));
                foreach ($ghostFids as $gfid) {
                    foreach ($candPins as $cPin) {
                        $this->commandService->queueCommand($dev->serial_number, "DATA DELETE FINGERTMP\tPIN={$cPin}\tFID={$gfid}");
                        $stats['cleaned_ghosts']++;
                    }
                }
            }
        }

        return $stats;
    }

    protected function buildSoapMultiRequest(Devices $device, string $xmlBody, int $timeout = 2): array
    {
        $soapPort = (int) ($device->soap_port ?: 80);
        $payload = '<?xml version="1.0" encoding="utf-8" standalone="no"?>'
            . trim(str_replace(["\n", "\r"], '', $xmlBody));

        return [
            'url' => "http://{$device->ip_address}:{$soapPort}/iWsService",
            'method' => 'POST',
            'body' => $payload,
            'headers' => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: ""',
            ],
            'timeout' => $timeout,
        ];
    }

    protected function executeCurlMultiBatch(array $requests): array
    {
        $mh = curl_multi_init();
        $handles = [];
        $results = [];

        foreach ($requests as $key => $req) {
            $ch = curl_init($req['url']);
            $timeout = max(1, (int) ($req['timeout'] ?? 2));
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT => $timeout,
            ];

            if (($req['method'] ?? 'GET') === 'POST') {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = $req['body'] ?? '';
                if (!empty($req['headers'])) {
                    $opts[CURLOPT_HTTPHEADER] = $req['headers'];
                }
            }

            curl_setopt_array($ch, $opts);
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
            $results[$key] = [
                'body' => is_string($body) ? $body : '',
                'error' => curl_error($ch),
            ];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        return $results;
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
