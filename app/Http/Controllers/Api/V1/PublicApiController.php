<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WabaAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Contacts\PhoneNormalizer;
use App\Services\TenantContext;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicApiController extends Controller
{
    public function sendMessage(
        Request $request,
        TenantContext $tenantContext,
        PhoneNormalizer $normalizer,
        WhatsAppManager $whatsAppManager,
    ): JsonResponse {
        $validated = $request->validate([
            'to' => ['required', 'string', 'max:32'],
            'type' => ['required', 'in:template,text'],
            'waba_account_id' => ['nullable', 'integer'],
            'template_name' => ['required_if:type,template', 'string', 'max:128'],
            'language' => ['nullable', 'string', 'max:24'],
            'components' => ['nullable', 'array'],
            'body' => ['required_if:type,text', 'string', 'max:4096'],
            'preview_url' => ['nullable', 'boolean'],
        ]);

        $tenant = $tenantContext->getTenant();
        $account = ! empty($validated['waba_account_id'])
            ? WabaAccount::forTenant($tenant)->where('is_active', true)->findOrFail($validated['waba_account_id'])
            : WabaAccount::forTenant($tenant)->where('is_active', true)->latest('id')->firstOrFail();

        $e164 = $normalizer->toE164($validated['to']);
        if ($e164 === null) {
            return response()->json(['message' => 'Invalid recipient phone number.'], 422);
        }

        $waId = $normalizer->toWaId($e164);

        $contact = Contact::firstOrCreate(
            ['tenant_id' => $tenant->id, 'wa_id' => $waId],
            ['waba_account_id' => $account->id, 'phone' => $waId, 'phone_e164' => $e164]
        );

        $conversation = Conversation::firstOrCreate(
            ['tenant_id' => $tenant->id, 'waba_account_id' => $account->id, 'contact_id' => $contact->id],
            ['status' => 'open']
        );

        if ($validated['type'] === 'text' && ! $conversation->hasOpenWindow()) {
            return response()->json([
                'message' => '24h customer service window is closed; send a template message instead.',
            ], 422);
        }

        $driver = $whatsAppManager->driver($account);

        if ($validated['type'] === 'template') {
            $res = $driver->sendTemplateMessage(
                to: $waId,
                templateName: $validated['template_name'],
                languageCode: $validated['language'] ?? 'en_US',
                components: $validated['components'] ?? [],
            );
            $bodyText = "[Template: {$validated['template_name']}]";
        } else {
            $res = $driver->sendTextMessage(
                to: $waId,
                body: $validated['body'],
                previewUrl: (bool) ($validated['preview_url'] ?? false),
            );
            $bodyText = $validated['body'];
        }

        $wamid = $res['messages'][0]['id'] ?? null;

        $message = Message::create([
            'tenant_id' => $tenant->id,
            'waba_account_id' => $account->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $contact->id,
            'wamid' => $wamid,
            'direction' => 'outbound',
            'origin' => 'cloud_api',
            'type' => $validated['type'],
            'body' => $bodyText,
            'status' => 'sent',
            'is_billable' => true,
            'sent_at' => now(),
        ]);

        return response()->json([
            'message_id' => $message->id,
            'wamid' => $wamid,
            'status' => $message->status,
        ], 201);
    }

    public function listTemplates(Request $request, TenantContext $tenantContext): JsonResponse
    {
        $tenant = $tenantContext->getTenant();
        $status = $request->query('status');

        $templates = WhatsAppTemplate::forTenant($tenant)
            ->when($status, fn ($q) => $q->where('status', strtoupper((string) $status)))
            ->orderBy('name')
            ->get(['id', 'waba_account_id', 'meta_template_id', 'name', 'language', 'category', 'status', 'components_json']);

        return response()->json(['data' => $templates]);
    }

    public function upsertContact(
        Request $request,
        TenantContext $tenantContext,
        PhoneNormalizer $normalizer,
    ): JsonResponse {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'name' => ['nullable', 'string', 'max:255'],
            'attributes' => ['nullable', 'array'],
            'tags' => ['nullable', 'array'],
            'opted_in' => ['nullable', 'boolean'],
        ]);

        $e164 = $normalizer->toE164($validated['phone']);
        if ($e164 === null) {
            return response()->json(['message' => 'Invalid phone number.'], 422);
        }

        $tenant = $tenantContext->getTenant();
        $waId = $normalizer->toWaId($e164);

        $contact = Contact::updateOrCreate(
            ['tenant_id' => $tenant->id, 'wa_id' => $waId],
            array_filter([
                'phone' => $waId,
                'phone_e164' => $e164,
                'name' => $validated['name'] ?? null,
                'attributes_json' => $validated['attributes'] ?? null,
                'tags_json' => $validated['tags'] ?? null,
                'opted_in' => $validated['opted_in'] ?? true,
            ], fn ($v) => $v !== null)
        );

        return response()->json(['data' => $contact], 200);
    }

    public function getMessageStatus(string $wamid, TenantContext $tenantContext): JsonResponse
    {
        $tenant = $tenantContext->getTenant();

        $message = Message::forTenant($tenant)
            ->where('wamid', $wamid)
            ->firstOrFail();

        return response()->json([
            'data' => [
                'id' => $message->id,
                'wamid' => $message->wamid,
                'direction' => $message->direction,
                'origin' => $message->origin,
                'type' => $message->type,
                'status' => $message->status,
                'sent_at' => $message->sent_at?->toIso8601String(),
                'delivered_at' => $message->delivered_at?->toIso8601String(),
                'read_at' => $message->read_at?->toIso8601String(),
            ],
        ]);
    }
}
