<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $commodity }} price alert</title>
</head>
<body style="font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;background:#f4f6f9;margin:0;padding:20px;color:#333333;">
<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #eef2f6;">
    <div style="background:#0783df;padding:22px 36px;color:#ffffff;">
        <div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;opacity:.85;">Epignosis Insights · Price Alert</div>
        <h1 style="margin:6px 0 0;font-size:20px;font-weight:700;">{{ $commodity }}</h1>
    </div>
    <div style="padding:30px 36px;">
        <p style="margin:0 0 18px;font-size:15px;">Hi {{ $name }},</p>
        <p style="margin:0 0 22px;font-size:15px;line-height:1.55;">Your price alert was triggered by the {{ $periodLabel }} update for <b>{{ $where }}</b>.</p>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7fafd;border:1px solid #e3edf7;border-radius:10px;">
            <tr>
                <td style="padding:18px 22px;">
                    <div style="font-size:12px;color:#6b7280;text-transform:uppercase;letter-spacing:.06em;">Price · {{ $periodLabel }}</div>
                    <div style="font-size:28px;font-weight:700;color:#111827;margin-top:4px;">{{ $price }}</div>
                    @if($change)
                        <div style="font-size:14px;font-weight:600;margin-top:4px;color:{{ $down ? '#dc2626' : '#059669' }};">{{ $down ? '▼' : '▲' }} {{ $change }}</div>
                    @endif
                </td>
            </tr>
        </table>

        <p style="margin:20px 0 6px;font-size:13px;color:#6b7280;">Your condition</p>
        <p style="margin:0 0 26px;font-size:14.5px;color:#111827;">{{ $condition }}</p>

        <a href="{{ $trackerUrl }}" style="display:inline-block;background:#0783df;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:8px;">View price history and outlook</a>

        <p style="margin:30px 0 0;font-size:12px;color:#9ca3af;line-height:1.6;">
            You receive this email because you set a price alert on epignosisinsights.com.
            <a href="{{ $stopUrl }}" style="color:#6b7280;">Stop this alert</a>
        </p>
    </div>
</div>
</body>
</html>
