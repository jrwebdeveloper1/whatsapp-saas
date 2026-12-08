<?php

namespace App\Services\Chatbot;

use App\Events\MessageReceived;
use App\Models\ChatbotFlow;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WabaAccount;
use App\Services\Inbox\RoundRobinAssigner;
use App\Services\ModuleManager;
use App\Services\Webhooks\OutboundWebhookDispatcher;
use App\Services\WhatsApp\MetaCapiService;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Facades\Http;
use Throwable;

class ChatbotEngine
{
    public function __construct(
        private readonly ChatbotSessionStore $sessionStore,
        private readonly ModuleManager $moduleManager,
        private readonly WhatsAppManager $whatsAppManager,
        private readonly RoundRobinAssigner $roundRobinAssigner,
        private readonly OutboundWebhookDispatcher $outboundWebhooks,
        private readonly MetaCapiService $metaCapiService,
    ) {}

    public function handleInbound(
        WabaAccount $account,
        Conversation $conversation,
        Contact $contact,
        Message $inboundMessage,
    ): void {
        if ($conversation->bot_paused || ! $account->tenant) {
            return;
        }

        if (! $this->moduleManager->isEnabled('chatbot', $account->tenant)) {
            return;
        }

        if ($this->sessionStore->recordTurnAndCheckLoop($account->id, $contact->wa_id, (string) ($inboundMessage->body ?? ''))) {
            $conversation->forceFill([
                'bot_paused' => true,
                'bot_paused_by' => 'loop_breaker',
            ])->save();
            $this->sessionStore->forget($account->id, $contact->wa_id);

            return;
        }

        $session = $this->sessionStore->get($account->id, $contact->wa_id);
        $flow = null;
        $currentNodeId = null;

        if ($session && ! empty($session['flow_id'])) {
            $flow = ChatbotFlow::where('waba_account_id', $account->id)
                ->where('is_active', true)
                ->find($session['flow_id']);
            $currentNodeId = $session['next_node_id'] ?? null;
        }

        if (! $flow) {
            $flow = $this->matchTriggerFlow($account, $inboundMessage);
            if (! $flow) {
                if ($inboundMessage->type === 'interactive') {
                    // Stale Interactive Button/List tap from expired session -> route cleanly to Shared Inbox
                    $this->roundRobinAssigner->assignNextAgent($conversation);
                }

                return;
            }
            $session = [
                'flow_id' => $flow->id,
                'variables' => ['last_input' => $inboundMessage->body ?? ''],
            ];
            $currentNodeId = $this->findTriggerNodeId($flow);
        } else {
            $session['variables']['last_input'] = $inboundMessage->body ?? '';
        }

        $nodesById = collect($flow->nodes_json ?? [])->keyBy('id');
        $edges = collect($flow->edges_json ?? []);
        $driver = $this->whatsAppManager->driver($account);

        $hops = 0;
        while ($currentNodeId && $hops < 10) {
            $hops++;
            $node = $nodesById->get($currentNodeId);
            if (! is_array($node)) {
                break;
            }

            $type = (string) ($node['type'] ?? '');
            $data = (array) ($node['data'] ?? []);
            $branch = null;

            if ($type === 'text_media') {
                $text = $this->interpolate((string) ($data['text'] ?? ''), $session['variables'] ?? []);
                if ($text !== '') {
                    $res = $driver->sendTextMessage($contact->wa_id, $text);
                    $this->recordBotMessage($account, $conversation, $contact, 'text', $text, $res);
                }
            } elseif ($type === 'interactive_buttons') {
                $text = $this->interpolate((string) ($data['text'] ?? 'Choose an option:'), $session['variables'] ?? []);
                $buttons = array_slice((array) ($data['buttons'] ?? []), 0, 3);
                $res = $driver->sendInteractiveButtons($contact->wa_id, $text, $buttons);
                $this->recordBotMessage($account, $conversation, $contact, 'interactive', $text, $res);

                $nextEdge = $edges->firstWhere('source', $currentNodeId);
                $session['next_node_id'] = $nextEdge['target'] ?? null;
                $this->sessionStore->put($account->id, $contact->wa_id, $session);

                return;
            } elseif ($type === 'list_menu') {
                $text = $this->interpolate((string) ($data['text'] ?? 'Select from menu:'), $session['variables'] ?? []);
                $rows = array_slice((array) ($data['rows'] ?? []), 0, 10);
                $res = $driver->sendInteractiveList($contact->wa_id, $text, (string) ($data['button_label'] ?? 'Options'), $rows);
                $this->recordBotMessage($account, $conversation, $contact, 'interactive', $text, $res);

                $nextEdge = $edges->firstWhere('source', $currentNodeId);
                $session['next_node_id'] = $nextEdge['target'] ?? null;
                $this->sessionStore->put($account->id, $contact->wa_id, $session);

                return;
            } elseif ($type === 'conditional') {
                $needle = strtolower((string) ($data['value'] ?? ''));
                $haystack = strtolower((string) ($session['variables']['last_input'] ?? ''));
                $matched = $needle !== '' && str_contains($haystack, $needle);
                $branch = $matched ? 'true' : 'false';
            } elseif ($type === 'http_api_call') {
                try {
                    $method = strtoupper((string) ($data['method'] ?? 'GET'));
                    $url = (string) ($data['url'] ?? '');
                    if ($url !== '') {
                        $resp = Http::timeout(10)->send($method, $url);
                        $session['variables']['api_status'] = $resp->status();
                        $session['variables']['api_body'] = $resp->json() ?? $resp->body();
                    }
                } catch (Throwable) {
                    $session['variables']['api_status'] = 500;
                }
            } elseif ($type === 'human_handoff') {
                $conversation->forceFill([
                    'bot_paused' => true,
                    'bot_paused_by' => 'handoff',
                ])->save();
                $this->roundRobinAssigner->assignNextAgent($conversation);
                $this->sessionStore->forget($account->id, $contact->wa_id);

                $this->outboundWebhooks->dispatch($account->tenant_id, 'bot.handoff', [
                    'conversation_id' => $conversation->id,
                    'contact_wa_id' => $contact->wa_id,
                    'assigned_agent_id' => $conversation->assigned_agent_id,
                ]);

                if (! empty($data['text'])) {
                    $res = $driver->sendTextMessage($contact->wa_id, (string) $data['text']);
                    $this->recordBotMessage($account, $conversation, $contact, 'text', (string) $data['text'], $res);
                }

                return;
            } elseif (in_array($type, ['whatsapp_flow', 'product_catalog'], true)) {
                if ($this->moduleManager->isEnabled('flows_commerce', $account->tenant)) {
                    $text = (string) ($data['text'] ?? 'Please complete this interactive step.');
                    $res = $driver->sendTextMessage($contact->wa_id, $text);
                    $this->recordBotMessage($account, $conversation, $contact, 'interactive', $text, $res);
                }
            } elseif ($type === 'ai_rag_reply') {
                if ($this->moduleManager->isEnabled('ai_assistant', $account->tenant)) {
                    $prompt = (string) ($data['system_prompt'] ?? 'Helpful assistant');
                    $reply = $this->interpolate(
                        (string) ($data['fallback_reply'] ?? "AI Assistant ({$prompt}): Thanks for your message!"),
                        $session['variables'] ?? []
                    );
                    $res = $driver->sendTextMessage($contact->wa_id, $reply);
                    $this->recordBotMessage($account, $conversation, $contact, 'text', $reply, $res);
                }
            } elseif ($type === 'meta_capi') {
                $ctwaClid = (string) ($inboundMessage->referral_json['ctwa_clid'] ?? ($data['ctwa_clid'] ?? ''));
                if ($ctwaClid !== '') {
                    try {
                        $this->metaCapiService->sendConversion(
                            account: $account,
                            eventName: (string) ($data['event_name'] ?? 'Lead'),
                            ctwaClid: $ctwaClid,
                            value: isset($data['value']) ? (float) $data['value'] : null,
                        );
                    } catch (Throwable) {
                    }
                }
            }

            $nextEdge = $branch !== null
                ? $edges->first(fn ($e) => ($e['source'] ?? null) === $currentNodeId && ($e['label'] ?? null) === $branch)
                : $edges->firstWhere('source', $currentNodeId);

            $currentNodeId = $nextEdge['target'] ?? null;
        }

        $this->sessionStore->forget($account->id, $contact->wa_id);
    }

    private function matchTriggerFlow(WabaAccount $account, Message $message): ?ChatbotFlow
    {
        $flows = ChatbotFlow::where('waba_account_id', $account->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $body = trim((string) ($message->body ?? ''));

        foreach ($flows as $flow) {
            if ($flow->trigger_type === 'ctwa_ad' && ! empty($message->referral_json)) {
                return $flow;
            }

            if ($flow->trigger_type === 'keyword' && ! empty($flow->trigger_value)) {
                if (str_contains(strtolower($body), strtolower($flow->trigger_value))) {
                    return $flow;
                }
            }

            if ($flow->trigger_type === 'regex' && ! empty($flow->trigger_value)) {
                if (@preg_match($flow->trigger_value, $body) === 1) {
                    return $flow;
                }
            }
        }

        return null;
    }

    private function findTriggerNodeId(ChatbotFlow $flow): ?string
    {
        $nodes = $flow->nodes_json ?? [];
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'trigger') {
                return (string) $node['id'];
            }
        }

        return $nodes[0]['id'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function interpolate(string $text, array $variables): string
    {
        foreach ($variables as $key => $val) {
            if (is_scalar($val)) {
                $text = str_replace("{{{$key}}}", (string) $val, $text);
            }
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function recordBotMessage(
        WabaAccount $account,
        Conversation $conversation,
        Contact $contact,
        string $type,
        string $body,
        array $response,
    ): void {
        $msg = Message::create([
            'tenant_id' => $account->tenant_id,
            'waba_account_id' => $account->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $contact->id,
            'wamid' => $response['messages'][0]['id'] ?? null,
            'direction' => 'outbound',
            'origin' => 'cloud_api_bot',
            'type' => $type,
            'body' => $body,
            'status' => 'sent',
            'is_billable' => true,
            'sent_at' => now(),
        ]);

        event(MessageReceived::fromMessage($msg));
    }
}
