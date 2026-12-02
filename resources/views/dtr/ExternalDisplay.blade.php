@php
    $secondOutVal = $dailyLog['second_outPrint'] ?? ($dailyLog['second_out'] ?? null);
    $hasActualTime = ($dailyLog['first_out'] ?? null) || ($dailyLog['second_in'] ?? null) || $secondOutVal;
    $extApp = $dailyLog['external_application'] ?? null;
    $hasExternalApp = !$hasActualTime && !empty($extApp) && !empty($extApp['print_label']) && (($dailyLog['first_in'] ?? null) === $extApp['print_label']);
@endphp
<tr>
    <td style="width: 35px !important;font-size:10px;font-weight:bold">{{ $dailyLog['day'] }}</td>
    <td style="font-weight:bold;text-transform: capitalize; color:#010b0f; font-size:10px;width: 35px !important;">
        {{ $dailyLog['day_short'] }}
    </td>
    @if ($hasExternalApp)
        <td colspan="6" style="text-align: center;"><span style="padding-right:60px !important">{{ $extApp['print_label'] }}</span></td>
    @else
        <td>{{ $dailyLog['first_in'] ?? '' }}</td>
        <td>{{ $dailyLog['first_out'] ?? '' }}</td>
        <td>{{ $dailyLog['second_in'] ?? '' }}</td>
        <td>{{ $secondOutVal ?? '' }}</td>
        <td></td>
        <td></td>
    @endif
</tr>
