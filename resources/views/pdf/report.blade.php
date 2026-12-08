<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>PulseWA Analytics Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #18181b; margin: 28px; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        .muted { color: #71717a; font-size: 11px; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; margin-bottom: 20px; }
        th, td { border: 1px solid #e4e4e7; padding: 6px 8px; text-align: left; }
        th { background: #f4f4f5; font-size: 11px; }
    </style>
</head>
<body>
    <h1>Analytics & Delivery Report</h1>
    <div class="muted">Period: {{ $from }} to {{ $to }}</div>

    <h3>Delivery Funnel</h3>
    <table>
        <tr><th>Queued</th><th>Sent</th><th>Delivered</th><th>Read</th><th>Replied</th><th>Failed</th></tr>
        <tr>
            <td>{{ $summary['funnel']['queued'] }}</td>
            <td>{{ $summary['funnel']['sent'] }}</td>
            <td>{{ $summary['funnel']['delivered'] }}</td>
            <td>{{ $summary['funnel']['read'] }}</td>
            <td>{{ $summary['funnel']['replied'] }}</td>
            <td>{{ $summary['funnel']['failed'] }}</td>
        </tr>
    </table>

    <h3>Channel Split & SLA</h3>
    <table>
        <tr><th>Mobile App Free Echoes</th><th>Cloud API</th><th>Avg FRT (sec)</th><th>Avg Resolution (sec)</th></tr>
        <tr>
            <td>{{ $summary['channel_split']['mobile_app_free_echoes'] }}</td>
            <td>{{ $summary['channel_split']['cloud_api'] }}</td>
            <td>{{ $summary['sla']['avg_frt_seconds'] ?? '—' }}</td>
            <td>{{ $summary['sla']['avg_resolution_seconds'] ?? '—' }}</td>
        </tr>
    </table>
</body>
</html>
