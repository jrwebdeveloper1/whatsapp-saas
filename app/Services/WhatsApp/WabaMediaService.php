<?php

namespace App\Services\WhatsApp;

use App\Exceptions\WhatsAppApiException;
use App\Models\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use RuntimeException;

class WabaMediaService
{
    public const MAX_BYTES = 26_214_400; // 25 MB

    /**
     * @var array<string, string>
     */
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/3gpp' => '3gp',
        'audio/aac' => 'aac',
        'audio/mp4' => 'm4a',
        'audio/mpeg' => 'mp3',
        'audio/amr' => 'amr',
        'audio/ogg' => 'ogg',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    public function downloadAndStore(Message $message): string
    {
        $account = $message->wabaAccount;

        if (! $account || empty($account->access_token) || empty($message->media_id)) {
            throw new RuntimeException("Message [{$message->id}] is missing WABA credentials or media_id.");
        }

        $version = config('services.meta.graph_version', 'v21.0');
        $metaResponse = Http::withToken($account->access_token)
            ->acceptJson()
            ->timeout(20)
            ->get("https://graph.facebook.com/{$version}/{$message->media_id}");

        if ($metaResponse->failed()) {
            throw WhatsAppApiException::fromResponse($metaResponse);
        }

        $meta = $metaResponse->json() ?? [];
        $downloadUrl = $meta['url'] ?? null;
        $mimeType = strtolower(trim(explode(';', (string) ($meta['mime_type'] ?? ''))[0]));
        $declaredSize = (int) ($meta['file_size'] ?? 0);

        if (empty($downloadUrl)) {
            throw new RuntimeException("Meta media lookup for [{$message->media_id}] returned no download URL.");
        }

        if (! array_key_exists($mimeType, self::MIME_EXTENSIONS)) {
            throw new InvalidArgumentException("Disallowed media MIME type [{$mimeType}].");
        }

        if ($declaredSize > self::MAX_BYTES) {
            throw new InvalidArgumentException("Media size [{$declaredSize}] exceeds maximum allowed bytes.");
        }

        $binaryResponse = Http::withToken($account->access_token)
            ->timeout(60)
            ->get($downloadUrl);

        if ($binaryResponse->failed()) {
            throw new RuntimeException("Failed to download Meta media binary for [{$message->media_id}].");
        }

        $binary = $binaryResponse->body();
        $actualSize = strlen($binary);

        if ($actualSize === 0 || $actualSize > self::MAX_BYTES) {
            throw new InvalidArgumentException("Downloaded media size [{$actualSize}] is invalid or exceeds limit.");
        }

        $ext = self::MIME_EXTENSIONS[$mimeType];
        $path = "tenants/{$message->tenant_id}/media/{$message->media_id}.{$ext}";

        $disk = Storage::disk(config('filesystems.media_disk', 's3'));
        $disk->put($path, $binary, [
            'visibility' => 'private',
            'ContentType' => $mimeType,
        ]);

        $message->forceFill([
            'media_path' => $path,
            'media_mime_type' => $mimeType,
            'media_size' => $actualSize,
        ])->save();

        return $path;
    }

    public function signedUrl(Message $message, int $ttlMinutes = 15): string
    {
        if (empty($message->media_path)) {
            throw new RuntimeException("Message [{$message->id}] has no stored media_path.");
        }

        $diskName = config('filesystems.media_disk', 's3');
        $disk = Storage::disk($diskName);

        if ($disk->getAdapter() instanceof AwsS3V3Adapter && $disk->providesTemporaryUrls()) {
            return $disk->temporaryUrl($message->media_path, now()->addMinutes($ttlMinutes));
        }

        return URL::temporarySignedRoute(
            'media.proxy',
            now()->addMinutes($ttlMinutes),
            ['message' => $message->id]
        );
    }
}
