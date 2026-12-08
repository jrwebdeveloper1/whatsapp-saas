<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaWebhookJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MetaWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        $expectedToken = (string) config('services.meta.webhook_verify_token');

        if (
            $mode === 'subscribe'
            && $expectedToken !== ''
            && is_string($token)
            && hash_equals($expectedToken, $token)
        ) {
            return response((string) $challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        abort(403, 'Invalid Meta webhook verify token.');
    }

    public function ingest(Request $request): JsonResponse
    {
        $secret = (string) config('services.meta.app_secret');
        $signatureHeader = (string) $request->header('X-Hub-Signature-256', '');

        if ($secret === '' || ! str_starts_with($signatureHeader, 'sha256=')) {
            abort(403, 'Missing or invalid webhook signature.');
        }

        $expectedSignature = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expectedSignature, $signatureHeader)) {
            abort(403, 'Webhook signature verification failed.');
        }

        $payload = $request->json()->all();

        if ($this->containsOnlyHistoryChanges($payload)) {
            ProcessMetaWebhookJob::dispatch($payload, 'webhooks-history-sync')
                ->onQueue('webhooks-history-sync');
        } else {
            ProcessMetaWebhookJob::dispatch($payload, 'webhooks-realtime')
                ->onQueue('webhooks-realtime');
        }

        return response()->json(['status' => 'accepted'], 200);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function containsOnlyHistoryChanges(array $payload): bool
    {
        $hasChanges = false;

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $hasChanges = true;
                if (($change['field'] ?? '') !== 'history') {
                    return false;
                }
            }
        }

        return $hasChanges;
    }
}
