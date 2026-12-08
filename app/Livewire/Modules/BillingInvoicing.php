<?php

namespace App\Livewire\Modules;

use App\Models\Invoice;
use App\Models\MonthlyServiceQuota;
use App\Models\WalletTransaction;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\WalletService;
use App\Services\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
#[Title('Billing & Invoicing — PulseWA')]
class BillingInvoicing extends Component
{
    public int $topupAmountDollars = 25;

    public string $currency = 'USD';

    public string $gstin = '';

    public function topUp(TenantContext $tenantContext, InvoiceService $invoiceService): void
    {
        $this->validate([
            'topupAmountDollars' => ['required', 'integer', 'min:1', 'max:100000'],
            'currency' => ['required', 'in:USD,INR'],
            'gstin' => ['nullable', 'string', 'max:32'],
        ]);

        $tenant = $tenantContext->getTenant();
        $invoice = $invoiceService->issueTopupInvoice(
            tenant: $tenant,
            amountCents: $this->topupAmountDollars * 100,
            currency: $this->currency,
            gstin: trim($this->gstin) ?: null,
            gateway: 'manual',
        );

        $this->dispatch('toast', [
            'title' => 'Wallet topped up',
            'message' => "Invoice {$invoice->invoice_number} issued.",
            'type' => 'success',
        ]);
    }

    public function downloadInvoice(int $invoiceId, TenantContext $tenantContext, InvoiceService $invoiceService): StreamedResponse
    {
        $invoice = Invoice::forTenant($tenantContext->getTenant())->findOrFail($invoiceId);
        $pdf = $invoiceService->renderPdf($invoice);

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, "{$invoice->invoice_number}.pdf", ['Content-Type' => 'application/pdf']);
    }

    public function render(TenantContext $tenantContext, WalletService $walletService)
    {
        $tenant = $tenantContext->getTenant();

        return view('livewire.modules.billing-invoicing', [
            'balanceCents' => $walletService->getBalance($tenant),
            'quotas' => MonthlyServiceQuota::forTenant($tenant)->with('wabaAccount')->where('year_month', now()->format('Y-m'))->get(),
            'transactions' => WalletTransaction::forTenant($tenant)->latest('id')->limit(20)->get(),
            'invoices' => Invoice::forTenant($tenant)->latest('id')->limit(20)->get(),
        ])->layoutData(['header' => 'Billing & Invoicing']);
    }
}
