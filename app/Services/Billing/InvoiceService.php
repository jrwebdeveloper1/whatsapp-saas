<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\WalletTransaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;

class InvoiceService
{
    public function __construct(
        private readonly WalletService $walletService,
    ) {}

    public function issueTopupInvoice(
        Tenant $tenant,
        int $amountCents,
        string $currency = 'USD',
        ?string $gstin = null,
        string $gateway = 'manual',
        ?string $reference = null,
    ): Invoice {
        $this->walletService->credit($tenant, $amountCents);

        WalletTransaction::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $tenant->id,
            'type' => 'topup',
            'gateway' => $gateway,
            'gateway_reference' => $reference,
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'description' => "Wallet top-up via {$gateway}",
        ]);

        $taxCents = ($gstin || strtoupper($currency) === 'INR')
            ? (int) round($amountCents * 0.18)
            : 0;

        $nextSeq = Invoice::withoutGlobalScope(TenantScope::class)->count() + 1;
        $invoiceNumber = sprintf('INV-%s-%04d', now()->format('Y'), $nextSeq);

        return Invoice::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $tenant->id,
            'invoice_number' => $invoiceNumber,
            'currency' => strtoupper($currency),
            'subtotal_cents' => $amountCents,
            'tax_cents' => $taxCents,
            'total_cents' => $amountCents + $taxCents,
            'gstin' => $gstin,
            'status' => 'paid',
            'line_items_json' => [[
                'description' => "WhatsApp Conversation Wallet Top-Up ({$gateway})",
                'amount_cents' => $amountCents,
            ]],
            'issued_at' => now(),
        ]);
    }

    public function renderPdf(Invoice $invoice): DomPdfWrapper
    {
        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'tenant' => $invoice->tenant,
        ]);
    }
}
