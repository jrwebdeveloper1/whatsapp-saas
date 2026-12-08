<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClientInterface;
use App\Enums\CampaignStatus;
use App\Exceptions\WhatsAppApiException;
use App\Models\Campaign;
use App\Models\WabaAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class MetaCloudDriver implements WhatsAppClientInterface
{
    private ?WabaAccount $account = null;

    public function __construct(?WabaAccount $account = null)
    {
        $this->account = $account;
    }

    public function forAccount(WabaAccount $account): self
    {
        $clone = clone $this;
        $clone->account = $account;

        return $clone;
    }

    public function testConnection(): array
    {
        return $this->getPhoneNumberProfile();
    }

    public function getPhoneNumberProfile(): array
    {
        $account = $this->requireAccount();

        $response = $this->client($account)->get("/{$account->phone_number_id}", [
            'fields' => 'id,display_phone_number,verified_name,quality_rating,messaging_limit_tier,code_verification_status',
        ]);

        return $this->unwrap($response);
    }

    public function sendTextMessage(string $to, string $body, bool $previewUrl = false): array
    {
        $account = $this->requireAccount();

        $response = $this->client($account)->post("/{$account->phone_number_id}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => [
                'preview_url' => $previewUrl,
                'body' => $body,
            ],
        ]);

        return $this->unwrap($response);
    }

    public function sendTemplateMessage(
        string $to,
        string $templateName,
        string $languageCode = 'en_US',
        array $components = [],
    ): array {
        $account = $this->requireAccount();

        $template = [
            'name' => $templateName,
            'language' => ['code' => $languageCode],
        ];

        if ($components !== []) {
            $template['components'] = $components;
        }

        $response = $this->client($account)->post("/{$account->phone_number_id}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ]);

        return $this->unwrap($response);
    }

    public function subscribeWebhooks(?string $wabaId = null): array
    {
        $account = $this->requireAccount();
        $targetWabaId = $wabaId ?? $account->waba_id;

        $response = $this->client($account)->post("/{$targetWabaId}/subscribed_apps");

        return $this->unwrap($response);
    }

    public function triggerCoexistenceSync(string $syncType): array
    {
        if (! in_array($syncType, ['smb_app_state_sync', 'history'], true)) {
            throw new InvalidArgumentException("Unsupported Coexistence sync_type [{$syncType}].");
        }

        $account = $this->requireAccount();

        $response = $this->client($account)->post("/{$account->phone_number_id}/smb_app_data", [
            'messaging_product' => 'whatsapp',
            'sync_type' => $syncType,
        ]);

        return $this->unwrap($response);
    }

    public function exchangeCodeForToken(string $code): array
    {
        $appId = config('services.meta.app_id');
        $appSecret = config('services.meta.app_secret');

        if (empty($appId) || empty($appSecret)) {
            throw new RuntimeException('Meta Tech Provider App ID and App Secret must be configured in services.meta.');
        }

        $response = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->timeout(20)
            ->get('/oauth/access_token', [
                'client_id' => $appId,
                'client_secret' => $appSecret,
                'code' => $code,
            ]);

        return $this->unwrap($response);
    }

    public function uploadMedia(string $fileContents, string $mimeType, string $fileName): string
    {
        $account = $this->requireAccount();

        $response = Http::baseUrl($this->baseUrl())
            ->withToken($account->access_token)
            ->acceptJson()
            ->timeout(60)
            ->attach('file', $fileContents, $fileName, ['Content-Type' => $mimeType])
            ->post("/{$account->phone_number_id}/media", [
                'messaging_product' => 'whatsapp',
                'type' => $mimeType,
            ]);

        $data = $this->unwrap($response);

        return (string) ($data['id'] ?? throw new RuntimeException('Meta media upload did not return a media id.'));
    }

    public function uploadMediaResumable(string $fileContents, string $mimeType, int $fileLength, ?string $fileName = null): string
    {
        $account = $this->requireAccount();
        $appId = config('services.meta.app_id');

        if (empty($appId)) {
            throw new RuntimeException('META_APP_ID must be configured for Meta Resumable Upload API.');
        }

        $sessionResponse = $this->client($account)->post("/{$appId}/uploads", [
            'file_length' => $fileLength,
            'file_type' => $mimeType,
            'file_name' => $fileName ?? ('template_media_' . time()),
        ]);

        $session = $this->unwrap($sessionResponse);
        $uploadId = $session['id'] ?? null;

        if (empty($uploadId)) {
            throw new RuntimeException('Meta Resumable Upload session did not return an upload id.');
        }

        $uploadResponse = Http::baseUrl($this->baseUrl())
            ->withHeaders([
                'Authorization' => 'OAuth ' . $account->access_token,
                'file_offset' => '0',
            ])
            ->withBody($fileContents, $mimeType)
            ->timeout(60)
            ->post("/{$uploadId}");

        $uploadData = $this->unwrap($uploadResponse);

        return (string) ($uploadData['h'] ?? throw new RuntimeException('Meta Resumable Upload did not return a header_handle.'));
    }

    public function createMessageTemplate(array $payload): array
    {
        $account = $this->requireAccount();

        $response = $this->client($account)->post("/{$account->waba_id}/message_templates", $payload);

        return $this->unwrap($response);
    }

    public function sendInteractiveButtons(string $to, string $body, array $buttons): array
    {
        $account = $this->requireAccount();
        $limited = array_slice($buttons, 0, 3);

        $response = $this->client($account)->post("/{$account->phone_number_id}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'button',
                'body' => ['text' => $body],
                'action' => [
                    'buttons' => array_map(fn (array $b) => [
                        'type' => 'reply',
                        'reply' => ['id' => $b['id'], 'title' => substr($b['title'], 0, 20)],
                    ], $limited),
                ],
            ],
        ]);

        return $this->unwrap($response);
    }

    public function sendInteractiveList(string $to, string $body, string $buttonLabel, array $rows): array
    {
        $account = $this->requireAccount();
        $limited = array_slice($rows, 0, 10);

        $response = $this->client($account)->post("/{$account->phone_number_id}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'list',
                'body' => ['text' => $body],
                'action' => [
                    'button' => substr($buttonLabel, 0, 20),
                    'sections' => [[
                        'title' => 'Options',
                        'rows' => array_map(fn (array $r) => [
                            'id' => $r['id'],
                            'title' => substr($r['title'], 0, 24),
                            'description' => substr($r['description'] ?? '', 0, 72),
                        ], $limited),
                    ]],
                ],
            ],
        ]);

        return $this->unwrap($response);
    }

    private function client(WabaAccount $account): PendingRequest
    {
        $token = $account->access_token;

        if (empty($token)) {
            throw new RuntimeException("WabaAccount [{$account->id}] does not have an access token.");
        }

        return Http::baseUrl($this->baseUrl())
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function baseUrl(): string
    {
        $version = config('services.meta.graph_version', 'v21.0');

        return "https://graph.facebook.com/{$version}";
    }

    private function requireAccount(): WabaAccount
    {
        if (! $this->account) {
            throw new RuntimeException('No WabaAccount bound to MetaCloudDriver. Call forAccount() first.');
        }

        return $this->account;
    }

    /**
     * @return array<string, mixed>
     */
    private function unwrap(Response $response): array
    {
        if ($response->failed()) {
            $exception = WhatsAppApiException::fromResponse($response);

            if ($exception->metaErrorCode === 190 && $this->account) {
                $this->account->forceFill([
                    'token_expired' => true,
                    'token_expired_at' => now(),
                ])->save();

                Campaign::where('waba_account_id', $this->account->id)
                    ->whereIn('status', [CampaignStatus::Running->value, CampaignStatus::Scheduled->value])
                    ->update([
                        'status' => CampaignStatus::Paused->value,
                        'paused_reason' => 'OAuthException (190): WhatsApp access token expired. Reconnect WhatsApp.',
                        'paused_at' => now(),
                    ]);
            }

            throw $exception;
        }

        return $response->json() ?? [];
    }
}
