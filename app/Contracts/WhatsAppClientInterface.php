<?php

namespace App\Contracts;

use App\Models\WabaAccount;

interface WhatsAppClientInterface
{
    /**
     * Bind the client to a specific tenant WABA account (runtime credentials).
     */
    public function forAccount(WabaAccount $account): self;

    /**
     * Verify credentials and fetch phone number metadata (display_phone_number, quality_rating, messaging_limit_tier).
     *
     * @return array<string, mixed>
     */
    public function testConnection(): array;

    /**
     * Fetch the WhatsApp Business phone number profile from Meta Graph API.
     *
     * @return array<string, mixed>
     */
    public function getPhoneNumberProfile(): array;

    /**
     * Send a plain text WhatsApp message.
     *
     * @return array<string, mixed>
     */
    public function sendTextMessage(string $to, string $body, bool $previewUrl = false): array;

    /**
     * Send an approved WhatsApp template message.
     *
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    public function sendTemplateMessage(
        string $to,
        string $templateName,
        string $languageCode = 'en_US',
        array $components = [],
    ): array;

    /**
     * Subscribe the Tech Provider app to the WABA's webhooks (POST /{WABA_ID}/subscribed_apps).
     *
     * @return array<string, mixed>
     */
    public function subscribeWebhooks(?string $wabaId = null): array;

    /**
     * Trigger Coexistence SMB app data sync (POST /{PHONE_NUMBER_ID}/smb_app_data).
     *
     * @return array<string, mixed>
     */
    public function triggerCoexistenceSync(string $syncType): array;

    /**
     * Exchange an Embedded Signup v4 authorization code for a business access token.
     *
     * @return array<string, mixed>
     */
    public function exchangeCodeForToken(string $code): array;

    /**
     * Upload media to Meta Cloud API (POST /{PHONE_NUMBER_ID}/media) and return meta media_id.
     */
    public function uploadMedia(string $fileContents, string $mimeType, string $fileName): string;

    /**
     * Upload media via Meta Resumable Upload API (POST /{APP_ID}/uploads) and return header_handle.
     */
    public function uploadMediaResumable(string $fileContents, string $mimeType, int $fileLength, ?string $fileName = null): string;

    /**
     * Submit a message template to Meta (POST /{WABA_ID}/message_templates).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createMessageTemplate(array $payload): array;

    /**
     * Send an interactive reply-buttons message (max 3 buttons).
     *
     * @param  array<int, array{id: string, title: string}>  $buttons
     * @return array<string, mixed>
     */
    public function sendInteractiveButtons(string $to, string $body, array $buttons): array;

    /**
     * Send an interactive list menu message (max 10 rows).
     *
     * @param  array<int, array{id: string, title: string, description?: string}>  $rows
     * @return array<string, mixed>
     */
    public function sendInteractiveList(string $to, string $body, string $buttonLabel, array $rows): array;
}
