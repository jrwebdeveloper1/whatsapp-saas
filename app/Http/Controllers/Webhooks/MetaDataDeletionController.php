<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaDataDeletionJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MetaDataDeletionController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $signedRequest = (string) $request->input('signed_request', '');
        $secret = (string) config('services.meta.app_secret');

        if ($secret === '' || ! str_contains($signedRequest, '.')) {
            abort(403, 'Invalid signed_request.');
        }

        [$encodedSig, $encodedPayload] = explode('.', $signedRequest, 2);
        $sig = $this->base64UrlDecode($encodedSig);
        $expectedSig = hash_hmac('sha256', $encodedPayload, $secret, true);

        if ($sig === false || ! hash_equals($expectedSig, $sig)) {
            abort(403, 'Invalid signed_request signature.');
        }

        $data = json_decode((string) $this->base64UrlDecode($encodedPayload), true);
        if (! is_array($data)) {
            abort(400, 'Malformed signed_request payload.');
        }

        $metaUserId = (string) ($data['user_id'] ?? 'unknown');
        $confirmationCode = 'DEL-' . strtoupper(Str::random(10));

        ProcessMetaDataDeletionJob::dispatch($metaUserId, $confirmationCode);

        return response()->json([
            'url' => route('meta.deletion-status', ['code' => $confirmationCode]),
            'confirmation_code' => $confirmationCode,
        ]);
    }

    public function status(string $code): View
    {
        return view('legal.data-deletion', ['code' => $code]);
    }

    private function base64UrlDecode(string $input): string|false
    {
        $remainder = strlen($input) % 4;
        if ($remainder) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($input, '-_', '+/'), true);
    }
}
