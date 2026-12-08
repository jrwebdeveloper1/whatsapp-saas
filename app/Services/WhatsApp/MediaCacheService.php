<?php

namespace App\Services\WhatsApp;

use App\Models\MediaCache;
use App\Models\Scopes\TenantScope;
use App\Models\WabaAccount;

class MediaCacheService
{
    public const TTL_DAYS = 25;

    public function __construct(
        private readonly WhatsAppManager $whatsAppManager,
    ) {}

    public function getOrUploadMediaId(
        WabaAccount $account,
        string $fileContents,
        string $mimeType,
        string $fileName,
    ): MediaCache {
        $hash = hash('sha256', $fileContents);

        $cached = MediaCache::withoutGlobalScope(TenantScope::class)
            ->where('waba_account_id', $account->id)
            ->where('file_hash', $hash)
            ->where('expires_at', '>', now())
            ->first();

        if ($cached && ! empty($cached->meta_media_id)) {
            return $cached;
        }

        $mediaId = $this->whatsAppManager->driver($account)
            ->uploadMedia($fileContents, $mimeType, $fileName);

        return MediaCache::withoutGlobalScope(TenantScope::class)->updateOrCreate(
            [
                'waba_account_id' => $account->id,
                'file_hash' => $hash,
            ],
            [
                'tenant_id' => $account->tenant_id,
                'mime_type' => $mimeType,
                'file_size' => strlen($fileContents),
                'meta_media_id' => $mediaId,
                'header_handle' => $cached?->header_handle,
                'expires_at' => now()->addDays(self::TTL_DAYS),
            ]
        );
    }

    public function getOrUploadHeaderHandle(
        WabaAccount $account,
        string $fileContents,
        string $mimeType,
        string $fileName,
    ): MediaCache {
        $hash = hash('sha256', $fileContents);

        $cached = MediaCache::withoutGlobalScope(TenantScope::class)
            ->where('waba_account_id', $account->id)
            ->where('file_hash', $hash)
            ->where('expires_at', '>', now())
            ->first();

        if ($cached && ! empty($cached->header_handle)) {
            return $cached;
        }

        $headerHandle = $this->whatsAppManager->driver($account)
            ->uploadMediaResumable($fileContents, $mimeType, strlen($fileContents), $fileName);

        return MediaCache::withoutGlobalScope(TenantScope::class)->updateOrCreate(
            [
                'waba_account_id' => $account->id,
                'file_hash' => $hash,
            ],
            [
                'tenant_id' => $account->tenant_id,
                'mime_type' => $mimeType,
                'file_size' => strlen($fileContents),
                'meta_media_id' => $cached?->meta_media_id,
                'header_handle' => $headerHandle,
                'expires_at' => now()->addDays(self::TTL_DAYS),
            ]
        );
    }
}
