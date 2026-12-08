<?php

namespace App\Services\WhatsApp;

use App\Enums\CampaignStatus;
use App\Enums\HistorySyncStatus;
use App\Enums\TenantRole;
use App\Enums\WabaQualityRating;
use App\Events\HistorySyncProgressed;
use App\Events\MessageReceived;
use App\Events\MessageStatusUpdated;
use App\Jobs\DownloadInboundMediaJob;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Scopes\TenantScope;
use App\Models\WabaAccount;
use App\Models\WebhookLog;
use App\Models\WhatsAppTemplate;
use App\Notifications\QualityRedAlertNotification;
use App\Services\AuditLogger;
use App\Services\Billing\MessageBillingService;
use App\Services\Chatbot\ChatbotEngine;
use App\Services\Contacts\PhoneNormalizer;
use App\Services\Inbox\BusinessHoursService;
use App\Services\Inbox\RoundRobinAssigner;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\Webhooks\OutboundWebhookDispatcher;
use App\Services\WhatsApp\WhatsAppManager;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class WebhookEventProcessor
{
    private const MEDIA_TYPES = ['image', 'video', 'audio', 'document', 'sticker'];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly RoundRobinAssigner $roundRobinAssigner,
        private readonly BusinessHoursService $businessHoursService,
        private readonly ChatbotEngine $chatbotEngine,
        private readonly ModuleManager $moduleManager,
        private readonly WhatsAppManager $whatsAppManager,
        private readonly OutboundWebhookDispatcher $outboundWebhooks,
        private readonly MessageBillingService $billingService,
        private readonly PhoneNormalizer $phoneNormalizer,
        private readonly MessageStatusTransition $statusTransition,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            $wabaId = (string) ($entry['id'] ?? '');

            foreach ($entry['changes'] ?? [] as $change) {
                $field = (string) ($change['field'] ?? '');
                $value = (array) ($change['value'] ?? []);

                $account = $this->resolveWabaAccount($wabaId, $value);
                if (! $account || ! $account->tenant) {
                    continue;
                }

                $this->tenantContext->runFor($account->tenant, function () use ($account, $field, $value): void {
                    WebhookLog::create([
                        'tenant_id' => $account->tenant_id,
                        'waba_account_id' => $account->id,
                        'event_type' => $field,
                        'payload_json' => $value,
                        'status' => 'processed',
                        'received_at' => now(),
                    ]);

                    match ($field) {
                        'messages' => $this->handleMessagesPipe($account, $value),
                        'smb_message_echoes' => $this->handleSmbMessageEchoes($account, $value),
                        'smb_app_state_sync' => $this->handleSmbAppStateSync($account, $value),
                        'history' => $this->handleHistoryChunk($account, $value),
                        'message_template_status_update' => $this->handleTemplateStatusUpdate($account, $value),
                        'phone_number_quality_update', 'account_update' => $this->handleQualityOrAccountUpdate($account, $field, $value),
                        default => null,
                    };
                });
            }
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function resolveWabaAccount(string $wabaId, array $value): ?WabaAccount
    {
        $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;

        if ($phoneNumberId) {
            $account = WabaAccount::withoutGlobalScope(TenantScope::class)
                ->with('tenant')
                ->where('phone_number_id', (string) $phoneNumberId)
                ->first();

            if ($account) {
                return $account;
            }
        }

        if ($wabaId !== '') {
            return WabaAccount::withoutGlobalScope(TenantScope::class)
                ->with('tenant')
                ->where('waba_id', $wabaId)
                ->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleMessagesPipe(WabaAccount $account, array $value): void
    {
        $contactsByWaId = [];
        foreach ($value['contacts'] ?? [] as $c) {
            if (! empty($c['wa_id'])) {
                $contactsByWaId[(string) $c['wa_id']] = $c['profile']['name'] ?? null;
            }
        }

        foreach ($value['messages'] ?? [] as $msg) {
            $wamid = (string) ($msg['id'] ?? '');
            $from = (string) ($msg['from'] ?? '');
            $type = (string) ($msg['type'] ?? 'text');

            if ($wamid === '' || $from === '') {
                continue;
            }

            $this->withWamidDedup($wamid, function () use ($account, $msg, $wamid, $from, $type, $contactsByWaId): void {
                if ($type === 'reaction') {
                    $targetWamid = (string) ($msg['reaction']['message_id'] ?? '');
                    $emoji = (string) ($msg['reaction']['emoji'] ?? '');
                    if ($targetWamid !== '') {
                        Message::where('wamid', $targetWamid)->update(['reaction_emoji' => $emoji !== '' ? $emoji : null]);
                    }

                    return;
                }

                $timestamp = isset($msg['timestamp']) ? Carbon::createFromTimestamp((int) $msg['timestamp']) : now();
                $bodyText = $this->extractReadableBody($msg, $type);
                $isOptOut = is_string($bodyText) && in_array(
                    strtoupper(trim($bodyText)),
                    ['STOP', 'UNSUBSCRIBE', 'STOPALL', 'CANCEL', 'END', 'QUIT'],
                    true
                );

                $canonicalWaId = $this->phoneNormalizer->canonicalWaId($from);
                $canonicalE164 = $this->phoneNormalizer->toE164($from) ?? ('+' . $canonicalWaId);

                $contact = Contact::updateOrCreate(
                    ['tenant_id' => $account->tenant_id, 'wa_id' => $canonicalWaId],
                    [
                        'waba_account_id' => $account->id,
                        'phone' => $canonicalWaId,
                        'phone_e164' => $canonicalE164,
                        'profile_name' => $contactsByWaId[$from] ?? null,
                        'last_inbound_at' => $timestamp,
                    ]
                );

                if ($isOptOut) {
                    $contact->forceFill([
                        'opted_in' => false,
                        'opted_out_at' => now(),
                    ])->save();

                    $this->auditLogger->log(
                        action: 'contact.opted_out',
                        auditable: $contact,
                        metadata: ['keyword' => strtoupper(trim($bodyText))],
                        tenantId: $account->tenant_id,
                    );
                }

                $conversation = Conversation::firstOrCreate(
                    [
                        'tenant_id' => $account->tenant_id,
                        'waba_account_id' => $account->id,
                        'contact_id' => $contact->id,
                    ],
                    ['status' => 'open']
                );

                $referral = $msg['referral'] ?? null;

                $convUpdates = [
                    'last_message_at' => $timestamp,
                    'window_expires_at' => $timestamp->copy()->addHours(24),
                ];
                if (is_array($referral) && $referral !== []) {
                    $convUpdates['free_entry_point_until'] = $timestamp->copy()->addHours(72);
                }
                $conversation->forceFill($convUpdates)->save();

                if ($this->moduleManager->isEnabled('shared_inbox', $account->tenant) && $conversation->assigned_agent_id === null) {
                    $this->roundRobinAssigner->assignNextAgent($conversation);
                }

                $mediaId = $this->extractMediaId($msg, $type);

                $message = Message::create([
                    'tenant_id' => $account->tenant_id,
                    'waba_account_id' => $account->id,
                    'conversation_id' => $conversation->id,
                    'contact_id' => $contact->id,
                    'wamid' => $wamid,
                    'context_wamid' => $msg['context']['id'] ?? null,
                    'direction' => 'inbound',
                    'origin' => 'cloud_api',
                    'type' => $type,
                    'body' => $bodyText,
                    'media_id' => $mediaId,
                    'status' => 'received',
                    'is_billable' => true,
                    'referral_json' => is_array($referral) ? $referral : null,
                    'payload_json' => $msg,
                    'sent_at' => $timestamp,
                ]);

                if ($mediaId !== null) {
                    DownloadInboundMediaJob::dispatch($message->id)->onQueue('media-sync');
                }

                event(MessageReceived::fromMessage($message));

                $this->outboundWebhooks->dispatch($account->tenant_id, 'message.received', [
                    'message_id' => $message->id,
                    'wamid' => $message->wamid,
                    'from' => $contact->phone_e164 ?? $contact->wa_id,
                    'type' => $message->type,
                    'body' => $message->body,
                ]);

                if (! $isOptOut) {
                    if ($this->moduleManager->isEnabled('shared_inbox', $account->tenant)
                        && ! $this->businessHoursService->isWithinBusinessHours($account->tenant, $timestamp)
                        && $conversation->hasOpenWindow()
                    ) {
                        $awayText = $this->businessHoursService->awayMessage($account->tenant);
                        try {
                            $awayRes = $this->whatsAppManager->driver($account)->sendTextMessage($contact->wa_id, $awayText);
                            Message::create([
                                'tenant_id' => $account->tenant_id,
                                'waba_account_id' => $account->id,
                                'conversation_id' => $conversation->id,
                                'contact_id' => $contact->id,
                                'wamid' => $awayRes['messages'][0]['id'] ?? null,
                                'direction' => 'outbound',
                                'origin' => 'cloud_api_bot',
                                'type' => 'text',
                                'body' => $awayText,
                                'status' => 'sent',
                                'is_billable' => true,
                                'sent_at' => now(),
                            ]);
                        } catch (\Throwable) {
                        }
                    }

                    $this->chatbotEngine->handleInbound($account, $conversation, $contact, $message);
                }
            });
        }

        foreach ($value['statuses'] ?? [] as $status) {
            $wamid = (string) ($status['id'] ?? '');
            $state = (string) ($status['status'] ?? '');

            if ($wamid === '' || $state === '') {
                continue;
            }

            $campaignMsg = CampaignMessage::where('wamid', $wamid)->first();
            if ($campaignMsg && $this->statusTransition->canTransition((string) $campaignMsg->status, $state)) {
                $cmUpdates = ['status' => $state];
                if ($state === 'delivered' && $campaignMsg->delivered_at === null) {
                    $cmUpdates['delivered_at'] = now();
                    $campaignMsg->campaign()->increment('delivered_count');
                } elseif ($state === 'read' && $campaignMsg->read_at === null) {
                    $cmUpdates['read_at'] = now();
                    $campaignMsg->campaign()->increment('read_count');
                } elseif ($state === 'failed' && $campaignMsg->failed_at === null) {
                    $cmUpdates['failed_at'] = now();
                    $campaignMsg->campaign()->increment('failed_count');
                }
                $campaignMsg->forceFill($cmUpdates)->save();
            }

            $message = Message::where('wamid', $wamid)->first();
            if (! $message || ! $this->statusTransition->canTransition((string) $message->status, $state)) {
                continue;
            }

            $updates = ['status' => $state];
            $newlyDelivered = false;
            if ($state === 'delivered' && $message->delivered_at === null) {
                $updates['delivered_at'] = now();
                $newlyDelivered = true;
            } elseif ($state === 'read' && $message->read_at === null) {
                $updates['read_at'] = now();
            }

            $message->forceFill($updates)->save();

            if ($newlyDelivered) {
                $this->billingService->billDeliveredMessage($message);
            }

            event(new MessageStatusUpdated(
                tenantId: $account->tenant_id,
                messageId: $message->id,
                wamid: $wamid,
                status: $state,
            ));

            $this->outboundWebhooks->dispatch($account->tenant_id, 'message.status', [
                'message_id' => $message->id,
                'wamid' => $wamid,
                'status' => $state,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleSmbMessageEchoes(WabaAccount $account, array $value): void
    {
        $account->forceFill([
            'last_app_echo_at' => now(),
            'coexistence_alert_day10_sent_at' => null,
            'coexistence_alert_day13_sent_at' => null,
        ])->save();

        foreach ($value['message_echoes'] ?? [] as $echo) {
            $wamid = (string) ($echo['id'] ?? '');
            $to = (string) ($echo['to'] ?? '');
            $type = (string) ($echo['type'] ?? 'text');

            if ($wamid === '' || $to === '') {
                continue;
            }

            $this->withWamidDedup($wamid, function () use ($account, $echo, $wamid, $to, $type): void {
                $canonicalTo = $this->phoneNormalizer->canonicalWaId($to);
                $contact = Contact::firstOrCreate(
                    ['tenant_id' => $account->tenant_id, 'wa_id' => $canonicalTo],
                    ['waba_account_id' => $account->id, 'phone' => $canonicalTo, 'phone_e164' => '+' . $canonicalTo]
                );

                $conversation = Conversation::firstOrCreate(
                    [
                        'tenant_id' => $account->tenant_id,
                        'waba_account_id' => $account->id,
                        'contact_id' => $contact->id,
                    ],
                    ['status' => 'open']
                );

                $timestamp = isset($echo['timestamp']) ? Carbon::createFromTimestamp((int) $echo['timestamp']) : now();
                // Coexistence Conflict Rule: mobile_app echo immediately pauses bot & does NOT extend window_expires_at
                $conversation->forceFill([
                    'last_message_at' => $timestamp,
                    'bot_paused' => true,
                    'bot_paused_by' => 'mobile_app',
                ])->save();

                $mediaId = $this->extractMediaId($echo, $type);

                $message = Message::create([
                    'tenant_id' => $account->tenant_id,
                    'waba_account_id' => $account->id,
                    'conversation_id' => $conversation->id,
                    'contact_id' => $contact->id,
                    'wamid' => $wamid,
                    'direction' => 'outbound',
                    'origin' => 'mobile_app',
                    'type' => $type,
                    'body' => $echo['text']['body'] ?? ($echo[$type]['caption'] ?? null),
                    'media_id' => $mediaId,
                    'status' => 'sent',
                    'is_billable' => false,
                    'payload_json' => $echo,
                    'sent_at' => $timestamp,
                ]);

                if ($mediaId !== null) {
                    DownloadInboundMediaJob::dispatch($message->id)->onQueue('media-sync');
                }

                event(MessageReceived::fromMessage($message));

                $this->outboundWebhooks->dispatch($account->tenant_id, 'message.echo', [
                    'message_id' => $message->id,
                    'wamid' => $message->wamid,
                    'to' => $contact->wa_id,
                    'origin' => $message->origin,
                    'body' => $message->body,
                ]);
            });
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleSmbAppStateSync(WabaAccount $account, array $value): void
    {
        $account->forceFill([
            'last_app_echo_at' => now(),
            'coexistence_alert_day10_sent_at' => null,
            'coexistence_alert_day13_sent_at' => null,
        ])->save();

        foreach ($value['state_sync'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'contact' && ! empty($item['contact']['phone_number'])) {
                $phone = (string) $item['contact']['phone_number'];
                Contact::updateOrCreate(
                    ['tenant_id' => $account->tenant_id, 'wa_id' => $phone],
                    [
                        'waba_account_id' => $account->id,
                        'phone' => $phone,
                        'name' => $item['contact']['full_name'] ?? $item['contact']['first_name'] ?? null,
                    ]
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleHistoryChunk(WabaAccount $account, array $value): void
    {
        $progress = (int) ($value['progress'] ?? $value['metadata']['progress'] ?? $account->history_sync_progress);
        $phase = strtoupper((string) ($value['status'] ?? $value['metadata']['phase'] ?? ''));

        $progress = max(0, min(100, $progress));
        $status = ($progress >= 100 || $phase === 'COMPLETED')
            ? HistorySyncStatus::Completed
            : HistorySyncStatus::Syncing;

        foreach ($value['threads'] ?? [] as $thread) {
            $threadWaId = (string) ($thread['id'] ?? '');
            foreach ($thread['messages'] ?? [] as $msg) {
                $wamid = (string) ($msg['id'] ?? '');
                $type = (string) ($msg['type'] ?? 'text');
                $fromMe = (bool) ($msg['from_me'] ?? false);
                $waId = $threadWaId !== '' ? $threadWaId : (string) ($msg['from'] ?? '');

                if ($wamid === '' || $waId === '') {
                    continue;
                }

                $this->withWamidDedup($wamid, function () use ($account, $msg, $wamid, $waId, $type, $fromMe): void {
                    $contact = Contact::firstOrCreate(
                        ['tenant_id' => $account->tenant_id, 'wa_id' => $waId],
                        ['waba_account_id' => $account->id, 'phone' => $waId]
                    );

                    $conversation = Conversation::firstOrCreate(
                        [
                            'tenant_id' => $account->tenant_id,
                            'waba_account_id' => $account->id,
                            'contact_id' => $contact->id,
                        ],
                        ['status' => 'open']
                    );

                    $timestamp = isset($msg['timestamp']) ? Carbon::createFromTimestamp((int) $msg['timestamp']) : now();

                    Message::create([
                        'tenant_id' => $account->tenant_id,
                        'waba_account_id' => $account->id,
                        'conversation_id' => $conversation->id,
                        'contact_id' => $contact->id,
                        'wamid' => $wamid,
                        'direction' => $fromMe ? 'outbound' : 'inbound',
                        'origin' => 'history_backfill',
                        'type' => $type,
                        'body' => $msg['text']['body'] ?? ($msg[$type]['caption'] ?? null),
                        'media_id' => $this->extractMediaId($msg, $type),
                        'status' => $fromMe ? 'sent' : 'received',
                        'is_billable' => false,
                        'payload_json' => $msg,
                        'sent_at' => $timestamp,
                    ]);
                });
            }
        }

        $account->forceFill([
            'history_sync_progress' => $progress,
            'history_sync_status' => $status,
            'last_app_echo_at' => now(),
        ])->save();

        event(new HistorySyncProgressed(
            tenantId: $account->tenant_id,
            wabaAccountId: $account->id,
            status: $status->value,
            progress: $progress,
        ));
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleTemplateStatusUpdate(WabaAccount $account, array $value): void
    {
        $name = (string) ($value['message_template_name'] ?? '');
        $language = (string) ($value['message_template_language'] ?? 'en_US');
        $eventStatus = strtoupper((string) ($value['event'] ?? 'PENDING'));

        if ($name === '') {
            return;
        }

        WhatsAppTemplate::updateOrCreate(
            [
                'waba_account_id' => $account->id,
                'name' => $name,
                'language' => $language,
            ],
            [
                'tenant_id' => $account->tenant_id,
                'meta_template_id' => isset($value['message_template_id']) ? (string) $value['message_template_id'] : null,
                'status' => $eventStatus,
                'rejected_reason' => $value['reason'] ?? null,
                'rejection_reason' => $value['reason'] ?? null,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleQualityOrAccountUpdate(WabaAccount $account, string $field, array $value): void
    {
        $rawRating = strtoupper((string) (
            $value['quality_rating']
            ?? $value['current_limit']
            ?? $value['event']
            ?? ''
        ));

        $rating = match (true) {
            str_contains($rawRating, 'RED') || $rawRating === 'FLAGGED' => WabaQualityRating::Red,
            str_contains($rawRating, 'YELLOW') => WabaQualityRating::Yellow,
            str_contains($rawRating, 'GREEN') => WabaQualityRating::Green,
            default => null,
        };

        if ($rating === null) {
            return;
        }

        $oldRating = $account->quality_rating?->value;
        $account->forceFill(['quality_rating' => $rating])->save();

        if ($rating === WabaQualityRating::Red) {
            $pausedCount = Campaign::where('waba_account_id', $account->id)
                ->where('status', CampaignStatus::Running->value)
                ->update([
                    'status' => CampaignStatus::PausedQualityDrop->value,
                    'paused_reason' => "Auto-paused: {$field} reported RED quality",
                    'paused_at' => now(),
                ]);

            $recipients = $account->tenant->users()
                ->wherePivotIn('role', [TenantRole::TenantOwner->value, TenantRole::Admin->value])
                ->get();

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new QualityRedAlertNotification($account, $pausedCount, "{$field}: {$rawRating}"));
            }

            $this->auditLogger->log(
                action: 'waba.quality_red_autopaused',
                auditable: $account,
                oldValues: ['quality_rating' => $oldRating],
                newValues: ['quality_rating' => 'RED', 'paused_campaigns' => $pausedCount],
                metadata: ['field' => $field, 'raw' => $rawRating],
                tenantId: $account->tenant_id,
            );
        }
    }

    private function withWamidDedup(string $wamid, callable $callback): void
    {
        $lock = Cache::lock("wamid:{$wamid}", 30);

        if (! $lock->get()) {
            return;
        }

        try {
            if (Message::where('wamid', $wamid)->exists()) {
                return;
            }

            $callback();
        } catch (UniqueConstraintViolationException) {
            // MySQL unique index safety net for concurrent duplicate delivery.
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $msg
     */
    private function extractMediaId(array $msg, string $type): ?string
    {
        if (! in_array($type, self::MEDIA_TYPES, true)) {
            return null;
        }

        $id = $msg[$type]['id'] ?? null;

        return $id ? (string) $id : null;
    }

    /**
     * @param  array<string, mixed>  $msg
     */
    private function extractReadableBody(array $msg, string $type): ?string
    {
        return match ($type) {
            'text' => $msg['text']['body'] ?? null,
            'location' => sprintf(
                '📍 %s (%s, %s)',
                $msg['location']['name'] ?? 'Location Pin',
                $msg['location']['latitude'] ?? '0',
                $msg['location']['longitude'] ?? '0'
            ),
            'contacts' => sprintf(
                '👤 %s (%s)',
                $msg['contacts'][0]['name']['formatted_name'] ?? 'Contact vCard',
                $msg['contacts'][0]['phones'][0]['phone'] ?? ''
            ),
            'sticker' => '[Sticker]',
            default => $msg[$type]['caption'] ?? null,
        };
    }
}
