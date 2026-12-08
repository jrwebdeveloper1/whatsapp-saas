<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\HistorySyncStatus;
use App\Http\Controllers\Controller;
use App\Models\Scopes\TenantScope;
use App\Models\WabaAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request, int $wabaAccount): Response
    {
        $account = WabaAccount::withoutGlobalScope(TenantScope::class)->findOrFail($wabaAccount);

        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        if (
            $mode === 'subscribe'
            && is_string($token)
            && $token !== ''
            && hash_equals((string) $account->webhook_verify_token, $token)
        ) {
            return response((string) $challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        abort(403, 'Invalid webhook verification token.');
    }

    public function handle(Request $request, int $wabaAccount): JsonResponse
    {
        $account = WabaAccount::withoutGlobalScope(TenantScope::class)->findOrFail($wabaAccount);
        $entries = $request->input('entry', []);

        $dirty = false;

        foreach ($entries as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $field = $change['field'] ?? '';
                $value = $change['value'] ?? [];

                if ($field === 'smb_message_echoes' || isset($value['message_echoes'])) {
                    $account->last_app_echo_at = now();
                    $account->coexistence_alert_day10_sent_at = null;
                    $account->coexistence_alert_day13_sent_at = null;
                    $dirty = true;
                }

                if (in_array($field, ['history', 'smb_app_state_sync'], true)) {
                    $progress = (int) ($value['progress'] ?? $value['metadata']['progress'] ?? $account->history_sync_progress);
                    $statusRaw = strtoupper((string) ($value['status'] ?? $value['metadata']['phase'] ?? ''));

                    $account->history_sync_progress = max(0, min(100, $progress));
                    $account->history_sync_status = ($progress >= 100 || $statusRaw === 'COMPLETED')
                        ? HistorySyncStatus::Completed
                        : HistorySyncStatus::Syncing;
                    $account->last_app_echo_at = now();
                    $dirty = true;
                }
            }
        }

        if ($dirty) {
            $account->save();
        }

        return response()->json(['status' => 'ok']);
    }
}
