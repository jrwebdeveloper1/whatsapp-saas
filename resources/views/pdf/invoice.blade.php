<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #18181b; margin: 32px; }
        .header { display: flex; justify-content: space-between; border-bottom: 1px solid #e4e4e7; padding-bottom: 16px; margin-bottom: 24px; }
        .title { font-size: 20px; font-weight: bold; }
        .muted { color: #71717a; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid #e4e4e7; }
        th { font-size: 11px; text-transform: uppercase; color: #71717a; }
        .right { text-align: right; }
        .totals { margin-top: 20px; width: 260px; margin-left: auto; }
        .totals td { border: none; padding: 4px 8px; }
        .grand { font-weight: bold; font-size: 14px; border-top: 1px solid #18181b !important; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <div class="title">PulseWA Tax Invoice</div>
            <div class="muted">Invoice #: {{ $invoice->invoice_number }}</div>
            <div class="muted">Issued: {{ $invoice->issued_at?->format('Y-m-d H:i') }}</div>
        </div>
        <div>
            <div><strong>Billed To:</strong> {{ $tenant?->name }}</div>
            @if($invoice->gstin)
                <div class="muted">GSTIN: {{ $invoice->gstin }}</div>
            @endif
            <div class="muted">Status: {{ strtoupper($invoice->status) }}</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Amount ({{ $invoice->currency }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach(($invoice->line_items_json ?? []) as $item)
                <tr>
                    <td>{{ $item['description'] ?? 'Wallet Top-Up' }}</td>
                    <td class="right">{{ number_format(($item['amount_cents'] ?? 0) / 100, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Subtotal</td>
            <td class="right">{{ $invoice->currency }} {{ number_format($invoice->subtotal_cents / 100, 2) }}</td>
        </tr>
        @if($invoice->tax_cents > 0)
            <tr>
                <td>GST (18%)</td>
                <td class="right">{{ $invoice->currency }} {{ number_format($invoice->tax_cents / 100, 2) }}</td>
            </tr>
        @endif
        <tr>
            <td class="grand">Total</td>
            <td class="right grand">{{ $invoice->currency }} {{ number_format($invoice->total_cents / 100, 2) }}</td>
        </tr>
    </table>
</body>
</html>
