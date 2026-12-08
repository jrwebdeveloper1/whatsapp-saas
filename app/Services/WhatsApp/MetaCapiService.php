<?php

namespace App\Services\WhatsApp;

use App\Exceptions\WhatsAppApiException;
use App\Models\WabaAccount;
use App\Services\ModuleManager;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class MetaCapiService
{
    public function __construct(
        private readonly ModuleManager $moduleManager,
    ) {}

    /**
     * Fire a Lead or Purchase conversion event to Meta Conversions API (CAPI) for CTWA leads.
     *
     * @return array<string, mixed>
     */
    public function sendConversion(
        WabaAccount $account,
        string $eventName,
        string $ctwaClid,
        ?float $value = null,
        string $currency = 'USD',
    ): array {
        if (! $this->moduleManager->isEnabled('chatbot', $account->tenant_id)
            && ! $this->moduleManager->isEnabled('shared_inbox', $account->tenant_id)) {
            throw new RuntimeException('Meta CAPI requires Chatbot or Shared Inbox module to be enabled.');
        }

        if (! in_array($eventName, ['Lead', 'Purchase'], true)) {
            throw new InvalidArgumentException("Unsupported CAPI event [{$eventName}]. Use Lead or Purchase.");
        }

        $pixelId = config('services.meta.pixel_id');
        $capiToken = config('services.meta.capi_token') ?: $account->access_token;
        $version = config('services.meta.graph_version', 'v21.0');

        if (empty($pixelId) || empty($capiToken)) {
            throw new RuntimeException('META_PIXEL_ID and CAPI access token must be configured.');
        }

        $eventData = [
            'event_name' => $eventName,
            'event_time' => time(),
            'action_source' => 'business_messaging',
            'messaging_channel' => 'whatsapp',
            'user_data' => [
                'ctwa_clid' => $ctwaClid,
            ],
        ];

        if ($value !== null) {
            $eventData['custom_data'] = [
                'currency' => strtoupper($currency),
                'value' => $value,
            ];
        }

        $response = Http::baseUrl("https://graph.facebook.com/{$version}")
            ->withToken($capiToken)
            ->acceptJson()
            ->post("/{$pixelId}/events", [
                'data' => [$eventData],
            ]);

        if ($response->failed()) {
            throw WhatsAppApiException::fromResponse($response);
        }

        return $response->json() ?? [];
    }
}
