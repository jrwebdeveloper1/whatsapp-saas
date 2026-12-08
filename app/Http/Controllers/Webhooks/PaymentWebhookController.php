<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function razorpay(Request $request, InvoiceService $invoiceService): JsonResponse
    {
        $secret = (string) config('services.razorpay.webhook_secret');
        $sig = (string) $request->header('X-Razorpay-Signature', '');

        if ($secret === '' || $sig === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $sig)) {
            abort(403, 'Invalid Razorpay signature.');
        }

        $entity = $request->input('payload.payment.entity', []);
        $notes = $entity['notes'] ?? [];
        $tenantId = (int) ($notes['tenant_id'] ?? 0);
        $amountCents = (int) ($entity['amount'] ?? 0);
        $currency = strtoupper((string) ($entity['currency'] ?? 'INR'));
        $gstin = $notes['gstin'] ?? null;
        $ref = (string) ($entity['id'] ?? '');

        $tenant = Tenant::findOrFail($tenantId);
        $invoice = $invoiceService->issueTopupInvoice($tenant, $amountCents, $currency, $gstin, 'razorpay', $ref);

        return response()->json(['status' => 'ok', 'invoice_number' => $invoice->invoice_number]);
    }

    public function stripe(Request $request, InvoiceService $invoiceService): JsonResponse
    {
        $secret = (string) config('services.stripe.webhook_secret');
        $header = (string) $request->header('Stripe-Signature', '');

        if ($secret === '' || $header === '') {
            abort(403, 'Missing Stripe signature.');
        }

        $parts = [];
        foreach (explode(',', $header) as $segment) {
            [$k, $v] = array_pad(explode('=', trim($segment), 2), 2, '');
            $parts[$k] = $v;
        }

        if (empty($parts['t']) || empty($parts['v1'])) {
            abort(403, 'Malformed Stripe signature.');
        }

        $expected = hash_hmac('sha256', $parts['t'] . '.' . $request->getContent(), $secret);
        if (! hash_equals($expected, $parts['v1'])) {
            abort(403, 'Invalid Stripe signature.');
        }

        $object = $request->input('data.object', []);
        $metadata = $object['metadata'] ?? [];
        $tenantId = (int) ($metadata['tenant_id'] ?? 0);
        $amountCents = (int) ($object['amount_received'] ?? $object['amount'] ?? 0);
        $currency = strtoupper((string) ($object['currency'] ?? 'USD'));
        $gstin = $metadata['gstin'] ?? null;
        $ref = (string) ($object['id'] ?? '');

        $tenant = Tenant::findOrFail($tenantId);
        $invoice = $invoiceService->issueTopupInvoice($tenant, $amountCents, $currency, $gstin, 'stripe', $ref);

        return response()->json(['status' => 'ok', 'invoice_number' => $invoice->invoice_number]);
    }
}
