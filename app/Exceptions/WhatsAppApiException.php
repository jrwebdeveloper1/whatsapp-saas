<?php

namespace App\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

class WhatsAppApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?int $metaErrorCode = null,
        public readonly ?int $metaSubcode = null,
        public readonly ?string $fbTraceId = null,
        public readonly array $payload = [],
    ) {
        parent::__construct($message, $statusCode);
    }

    public static function fromResponse(Response $response): self
    {
        $json = $response->json() ?? [];
        $error = $json['error'] ?? [];

        return new self(
            message: $error['message'] ?? ('Meta Graph API error (HTTP ' . $response->status() . ')'),
            statusCode: $response->status(),
            metaErrorCode: isset($error['code']) ? (int) $error['code'] : null,
            metaSubcode: isset($error['error_subcode']) ? (int) $error['error_subcode'] : null,
            fbTraceId: $error['fbtrace_id'] ?? null,
            payload: $json,
        );
    }
}
