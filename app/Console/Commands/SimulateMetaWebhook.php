<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class SimulateMetaWebhook extends Command
{
    protected $signature = 'whatsapp:simulate-webhook
        {type=messages : Payload type (messages, statuses, smb_message_echoes, history, phone_number_quality_update)}
        {--waba=waba-sim-1 : WABA ID}
        {--phone=phone-sim-1 : Phone Number ID}
        {--from=15551234567 : Sender/Recipient WA ID}
        {--text=Hello from simulator : Message body}
        {--wamid= : Optional WAMID}
        {--quality=RED : Quality rating for quality update}';

    protected $description = 'Generate and dispatch a signed X-Hub-Signature-256 Meta webhook payload for local testing.';

    public function handle(): int
    {
        $type = (string) $this->argument('type');
        $wabaId = (string) $this->option('waba');
        $phoneId = (string) $this->option('phone');
        $from = (string) $this->option('from');
        $text = (string) $this->option('text');
        $wamid = (string) ($this->option('wamid') ?: 'wamid.sim.' . Str::random(10));

        $value = match ($type) {
            'messages' => [
                'metadata' => ['phone_number_id' => $phoneId],
                'contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Simulated User']]],
                'messages' => [[
                    'id' => $wamid,
                    'from' => $from,
                    'timestamp' => (string) now()->timestamp,
                    'type' => 'text',
                    'text' => ['body' => $text],
                ]],
            ],
            'statuses' => [
                'metadata' => ['phone_number_id' => $phoneId],
                'statuses' => [['id' => $wamid, 'status' => 'delivered']],
            ],
            'smb_message_echoes' => [
                'metadata' => ['phone_number_id' => $phoneId],
                'message_echoes' => [[
                    'id' => $wamid,
                    'to' => $from,
                    'timestamp' => (string) now()->timestamp,
                    'type' => 'text',
                    'text' => ['body' => $text],
                ]],
            ],
            'history' => [
                'metadata' => ['phone_number_id' => $phoneId],
                'progress' => 100,
                'status' => 'COMPLETED',
                'threads' => [[
                    'id' => $from,
                    'messages' => [[
                        'id' => $wamid,
                        'from_me' => true,
                        'timestamp' => (string) now()->subHour()->timestamp,
                        'type' => 'text',
                        'text' => ['body' => $text],
                    ]],
                ]],
            ],
            'phone_number_quality_update' => [
                'metadata' => ['phone_number_id' => $phoneId],
                'quality_rating' => strtoupper((string) $this->option('quality')),
                'current_limit' => strtoupper((string) $this->option('quality')),
            ],
            default => null,
        };

        if ($value === null) {
            $this->error("Unsupported simulation type [{$type}].");

            return self::FAILURE;
        }

        $payload = [
            'entry' => [[
                'id' => $wabaId,
                'changes' => [[
                    'field' => $type,
                    'value' => $value,
                ]],
            ]],
        ];

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $secret = (string) (config('services.meta.app_secret') ?: 'sim-secret');
        config(['services.meta.app_secret' => $secret]);

        $signature = 'sha256=' . hash_hmac('sha256', $json, $secret);

        $request = Request::create('/api/webhooks/meta', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $json);

        $response = app()->handle($request);

        $this->info("Simulated [{$type}] webhook -> HTTP {$response->getStatusCode()} (wamid: {$wamid})");

        return $response->isSuccessful() ? self::SUCCESS : self::FAILURE;
    }
}
