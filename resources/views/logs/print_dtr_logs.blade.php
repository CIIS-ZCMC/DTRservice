<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DTR Logs - {{ $employeeName }} - {{ $date }}</title>
    <style>
        @page {
            margin: 30px 35px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1a1a1a;
            font-size: 10px;
        }

        #po {
            width: 100%;
        }

        /* Header logos + org info as a table (Dompdf-friendly) */
        #headerTable {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        #headerTable td {
            vertical-align: middle;
        }

        .logo-cell {
            width: 50px;
            text-align: center;
        }

        #zcmclogo {
            width: 55px;
         
        }

        #dohlogo {
            width: 70px;
        }

        .org-cell {
            text-align: center;
        }

        #rotp {
            font-size: 10px;
            font-weight: 400;
        }

        #zcmc {
            font-size: 12px;
            font-weight: bold;
        }

        #addr {
            font-size: 9px;
            font-weight: 400;
        }

        .title-block {
            text-align: center;
            margin-top: 20px;
            margin-bottom: 15px;
        }

        .title-block .main-title {
            font-size: 14px;
            font-weight: bold;
        }

        .title-block .sub-title {
            font-size: 11px;
            color: #656f74;
        }

        .title-block .doc-date {
            font-size: 15px;
            color: #0B60B0;
            font-weight: bold;
        }

        #infoTable {
            width: 100%;
            text-align: center;
            margin-bottom: 20px;
            border-collapse: collapse;
        }

        #infoTable td {
            font-size: 12px;
            padding: 2px 0;
        }

        #tabledate {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        #tabledate th {
            background-color: #f2f2f2;
            font-size: 9px;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            padding: 8px 4px;
            border: 1px solid #9e9999;
            color: #656f74;
        }

        #tabledate td {
            text-align: center;
            border: 1px solid #9e9999;
            font-size: 10px;
            padding: 8px;
            text-transform: uppercase;
        }

        .certification {
            text-align: left;
            margin-top: 30px;
        }

        .certification p {
            font-size: 10px;
            line-height: 1.3;
        }

        .signature {
            text-align: center;
            margin-top: 45px;
        }

        .signature .line {
            border-bottom: 1px solid #555;
            width: 60%;
            margin: 0 auto;
            height: 1px;
        }

        .signature span {
            font-size: 11px;
            font-weight: bold;
        }

        #footerTable {
            width: 100%;
            font-size: 9px;
            margin-top: 25px;
            border-collapse: collapse;
        }

        #footerTable .f1 {
            text-align: left;
        }

        #footerTable .f2 {
            text-align: right;
        }

        .no-data {
            text-align: center;
            padding: 40px;
            font-size: 14px;
            color: #999;
        }
    </style>
</head>
<body>
    @php
        $zcmcLogo = public_path('storage/logo/zcmc.jpeg');
        $dohLogo = public_path('storage/logo/doh.jpeg');
        $sections = $userSections ?? [[
            'employeeName' => $employeeName,
            'biometricId' => $biometricId ?? '',
            'designation' => $designation ?? null,
            'empId' => $empId ?? '',
            'logs' => $logs,
            'isMultipleDates' => !empty($isMultipleDates),
        ]];
    @endphp
    @foreach ($sections as $section)
        @php
            $secEmployeeName = $section['employeeName'];
            $secBiometricId = $section['biometricId'] ?? '';
            $secDesignation = $section['designation'] ?? null;
            $secEmpId = $section['empId'] ?? '';
            $secLogs = $section['logs'];
            $secIsMultipleDates = !empty($section['isMultipleDates']);
        @endphp
    <div id="po" style="{{ !$loop->last ? 'page-break-after: always;' : '' }}">
        <table id="headerTable">
            <tr>
                <td class="logo-cell" >
                    @if (file_exists($zcmcLogo))
                        <img id="zcmclogo" src="{{ $zcmcLogo }}" alt="zcmcLogo">
                    @endif
                </td>
                <td class="org-cell">
                    <span id="rotp">Republic of the Philippines<br>Department of Health</span><br>
                    <span id="zcmc">ZAMBOANGA CITY MEDICAL CENTER</span><br>
                    <span id="addr">DR. EVANGELISTA ST., STA. CATALINA, ZAMBOANGA CITY</span>
                </td>
                <td class="logo-cell">
                    @if (file_exists($dohLogo))
                        <img id="dohlogo" src="{{ $dohLogo }}" alt="dohLogo">
                    @endif
                </td>
            </tr>
        </table>

        <div class="title-block">
            <span class="main-title">
                DTR Logs
                @if(!empty($isViaAttendanceLogs))
                    <span style="font-size: 10px; color: #047857; background-color: #D1FAE5; border: 1px solid #10B981; padding: 2px 6px; border-radius: 4px; margin-left: 6px; vertical-align: middle; display: inline-block;">Via Attendance LOGs</span>
                @endif
            </span><br>
            <span class="sub-title">
                @if(!empty($isViaAttendanceLogs))
                    Attendance Records (Via Attendance LOGs)<br>
                @else
                    Device Daily Time Records<br>
                @endif
                User Management Information System
            </span><br>
            <span class="doc-date">{{ strtotime($date) !== false ? date('F j, Y', strtotime($date)) : $date }}</span>
        </div>

        <table id="infoTable">
            <tr>
                <td style="text-align:left;">{{ $secEmployeeName }}</td>
                <td style="text-align:right;font-size:13px;">Print Date : {{ date('m-d-Y') }}</td>
            </tr>
            <tr>
                <td style="text-align:left;font-size:12px;">
                  
                    @if ($secDesignation)
                        {{ $secDesignation }}<br>
                    @endif
                    @if ($secEmpId)
                        {{ $secEmpId }}<br>
                    @endif
                    @if ($secBiometricId)
                        Biometric ID: {{ $secBiometricId }}
                    @endif
                </td>
                <td></td>
            </tr>
        </table>

        @if ($noData || $secLogs->isEmpty())
            <div class="no-data">
                <p>No log entries found for {{ strtotime($date) !== false ? date('F j, Y', strtotime($date)) : $date }}.</p>
            </div>
        @else
            <table id="tabledate">
                <thead>
                    <tr>
                        <th>LOG<br><span style="font-size:8px;">Time Registered</span></th>
                        <th style="width:140px;">PULLED<br><span style="font-size:8px;">Time Pulled by Device</span></th>
                        <th style="width:150px;">Device Name</th>
                    </tr>
                </thead>
                <tbody>
                    @php $currentGroupDate = null; @endphp
                    @foreach ($secLogs as $item)
                        @if($secIsMultipleDates && $item->dtr_date !== $currentGroupDate)
                            @php $currentGroupDate = $item->dtr_date; @endphp
                            <tr style="background-color: #e5e7eb;">
                                <td colspan="3" style="text-align: left; font-weight: bold; font-size: 10px; padding: 5px 8px; color: #1f2937;">
                                    {{ date('F j, Y (l)', strtotime($item->dtr_date)) }}
                                </td>
                            </tr>
                        @endif
                        <tr>
                            <td style="font-weight:bold;">{{ $item->date_time ? date('h:i a', strtotime($item->date_time)) : '' }}</td>
                            <td style="font-weight:bold;">{{ $item->created_at ? date('Y-m-d h:i a', strtotime($item->created_at)) : '' }}</td>
                            <td>{{ $item->device_name ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="certification">
            @if(!empty($isViaAttendanceLogs))
                <p>I CERTIFY that the above records are true and correct as taken from the</p>
                <p>Attendance Logs (Via Attendance LOGs) of the Zamboanga City Medical Center.</p>
            @else
                <p>I CERTIFY that the above records are true and correct as taken from the</p>
                <p>biometric device logs of the Zamboanga City Medical Center.</p>
            @endif
        </div>

        <div class="signature">
            <span>{{ strtoupper($secEmployeeName) }}</span>
            <div class="line"></div>
        </div>

        @if (!empty($showReviewedBy))
            <div class="signature" style="margin-top: 45px;">
                <span style="font-size: 10px; color: #656f74;">Reviewed by:</span><br>
                <span>KRIZELLE MAE B. FALCASANTOS</span>
                <div class="line"></div>
            </div>
        @endif

        <table id="footerTable">
            <tr>
                <td class="f1">Generated by UMIS - DTR Service</td>
                <td class="f2">{{ date('m/d/Y h:i A') }}</td>
            </tr>
        </table>
    </div>
    @endforeach
</body>
</html>
