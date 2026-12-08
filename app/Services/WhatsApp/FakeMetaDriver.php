<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClientInterface;
use App\Models\WabaAccount;
use Illuminate\Support\Str;

class FakeMetaDriver implements WhatsAppClientInterface
{
    private ?WabaAccount $account = null;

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
        return [
            'id' => $this->account?->phone_number_id ?? 'fake_phone_1',
            'display_phone_number' => $this->account?->display_phone ?? '+1 555-010-0000',
            'verified_name' => 'PulseWA Sandbox',
            'quality_rating' => 'GREEN',
            'messaging_limit_tier' => 'TIER_10K',
        ];
    }

    public function sendTextMessage(string $to, string $body, bool $previewUrl = false): array
    {
        return ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.fake.' . Str::random(12)]]];
    }

    public function sendTemplateMessage(string $to, string $templateName, string $languageCode = 'en_US', array $components = []): array
    {
        return ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.fake.' . Str::random(12)]]];
    }

    public function subscribeWebhooks(?string $wabaId = null): array
    {
        return ['success' => true];
    }

    public function triggerCoexistenceSync(string $syncType): array
    {
        return ['success' => true, 'sync_type' => $syncType];
    }

    public function exchangeCodeForToken(string $code): array
    {
        return ['access_token' => 'EAAG_FAKE_' . Str::random(24), 'token_type' => 'bearer'];
    }

    public function uploadMedia(string $fileContents, string $mimeType, string $fileName): string
    {
        return 'fake_media_' . Str::random(10);
    }

    public function uploadMediaResumable(string $fileContents, string $mimeType, int $fileLength, ?string $fileName = null): string
    {
        return '4::fake_header_handle_' . Str::random(10);
    }

    public function createMessageTemplate(array $payload): array
    {
        return ['id' => 'fake_tpl_' . Str::random(8), 'status' => 'APPROVED'];
    }

    public function sendInteractiveButtons(string $to, string $body, array $buttons): array
    {
        return ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.fake.' . Str::random(12)]]];
    }

    public function sendInteractiveList(string $to, string $body, string $buttonLabel, array $rows): array
    {
        return ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.fake.' . Str::random(12)]]];
    }
}
