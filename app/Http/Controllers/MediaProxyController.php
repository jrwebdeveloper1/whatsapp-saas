<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\Scopes\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaProxyController extends Controller
{
    public function show(Request $request, int $message): StreamedResponse
    {
        $record = Message::withoutGlobalScope(TenantScope::class)->findOrFail($message);

        if (empty($record->media_path)) {
            abort(404);
        }

        $disk = Storage::disk(config('filesystems.media_disk', 's3'));

        if (! $disk->exists($record->media_path)) {
            abort(404);
        }

        return $disk->response($record->media_path, null, [
            'Content-Type' => $record->media_mime_type ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
