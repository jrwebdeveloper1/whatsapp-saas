<?php

namespace App\Livewire\Modules;

use App\Events\MessageReceived;
use App\Models\CannedResponse;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppTemplate;
use App\Services\Inbox\RoundRobinAssigner;
use App\Services\TenantContext;
use App\Services\WhatsApp\WhatsAppManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
#[Title('Shared Team Inbox — PulseWA')]
class SharedInbox extends Component
{
    public ?int $selectedConversationId = null;

    public string $filter = 'all';

    public string $search = '';

    public string $replyText = '';

    public ?int $selectedTemplateId = null;

    // Canned response creation
    public string $cannedShortcut = '';

    public string $cannedTitle = '';

    public string $cannedBody = '';

    public function mount(TenantContext $tenantContext): void
    {
        $tenant = $tenantContext->getTenant();
        $first = $tenant ? Conversation::forTenant($tenant)->latest('last_message_at')->first() : null;
        $this->selectedConversationId = $first?->id;
    }

    public function selectConversation(int $id): void
    {
        $this->selectedConversationId = $id;
        $this->replyText = '';
    }

    public function insertCanned(string $body): void
    {
        $this->replyText = $body;
    }

    public function createCannedResponse(TenantContext $tenantContext): void
    {
        $this->validate([
            'cannedShortcut' => ['required', 'string', 'max:64'],
            'cannedTitle' => ['required', 'string', 'max:120'],
            'cannedBody' => ['required', 'string', 'max:1000'],
        ]);

        $tenant = $tenantContext->getTenant();
        CannedResponse::updateOrCreate(
            ['tenant_id' => $tenant->id, 'shortcut' => ltrim(trim($this->cannedShortcut), '/')],
            ['title' => trim($this->cannedTitle), 'body' => trim($this->cannedBody)]
        );

        $this->reset(['cannedShortcut', 'cannedTitle', 'cannedBody']);
    }

    public function sendReply(TenantContext $tenantContext, WhatsAppManager $whatsAppManager): void
    {
        $this->validate(['replyText' => ['required', 'string', 'max:4096']]);

        $tenant = $tenantContext->getTenant();
        $conversation = Conversation::forTenant($tenant)->with(['contact', 'wabaAccount'])->findOrFail($this->selectedConversationId);

        if (! $conversation->hasOpenWindow()) {
            $this->dispatch('toast', [
                'title' => '24h Window Expired',
                'message' => 'Free-form replies are locked. Send an approved template instead.',
                'type' => 'warning',
            ]);

            return;
        }

        try {
            $res = $whatsAppManager->driver($conversation->wabaAccount)
                ->sendTextMessage($conversation->contact->wa_id, $this->replyText);

            $msg = Message::create([
                'tenant_id' => $tenant->id,
                'waba_account_id' => $conversation->waba_account_id,
                'conversation_id' => $conversation->id,
                'contact_id' => $conversation->contact_id,
                'wamid' => $res['messages'][0]['id'] ?? null,
                'direction' => 'outbound',
                'origin' => 'cloud_api_agent',
                'type' => 'text',
                'body' => $this->replyText,
                'status' => 'sent',
                'is_billable' => true,
                'sent_at' => now(),
            ]);

            $conversation->forceFill([
                'last_message_at' => now(),
                'assigned_agent_id' => $conversation->assigned_agent_id ?? auth()->id(),
            ])->save();

            event(MessageReceived::fromMessage($msg));
            $this->replyText = '';
        } catch (Throwable $e) {
            $this->dispatch('toast', ['title' => 'Send failed', 'message' => $e->getMessage(), 'type' => 'error']);
        }
    }

    public function sendTemplateReply(TenantContext $tenantContext, WhatsAppManager $whatsAppManager): void
    {
        $this->validate(['selectedTemplateId' => ['required', 'integer']]);

        $tenant = $tenantContext->getTenant();
        $conversation = Conversation::forTenant($tenant)->with(['contact', 'wabaAccount'])->findOrFail($this->selectedConversationId);
        $template = WhatsAppTemplate::forTenant($tenant)->findOrFail($this->selectedTemplateId);

        try {
            $res = $whatsAppManager->driver($conversation->wabaAccount)
                ->sendTemplateMessage($conversation->contact->wa_id, $template->name, $template->language);

            $msg = Message::create([
                'tenant_id' => $tenant->id,
                'waba_account_id' => $conversation->waba_account_id,
                'conversation_id' => $conversation->id,
                'contact_id' => $conversation->contact_id,
                'wamid' => $res['messages'][0]['id'] ?? null,
                'direction' => 'outbound',
                'origin' => 'cloud_api_agent',
                'type' => 'template',
                'body' => "[Template: {$template->name}]",
                'status' => 'sent',
                'is_billable' => true,
                'sent_at' => now(),
            ]);

            event(MessageReceived::fromMessage($msg));
            $this->selectedTemplateId = null;
        } catch (Throwable $e) {
            $this->dispatch('toast', ['title' => 'Template send failed', 'message' => $e->getMessage(), 'type' => 'error']);
        }
    }

    public function roundRobinAssign(TenantContext $tenantContext, RoundRobinAssigner $assigner): void
    {
        $conversation = Conversation::forTenant($tenantContext->getTenant())->findOrFail($this->selectedConversationId);
        $conversation->forceFill(['assigned_agent_id' => null])->save();
        $assigner->assignNextAgent($conversation);
    }

    public function resumeBot(TenantContext $tenantContext): void
    {
        $conversation = Conversation::forTenant($tenantContext->getTenant())->findOrFail($this->selectedConversationId);
        $conversation->forceFill(['bot_paused' => false, 'bot_paused_by' => null])->save();
    }

    public function render(TenantContext $tenantContext)
    {
        $tenant = $tenantContext->getTenant();

        $conversations = Conversation::forTenant($tenant)
            ->with(['contact', 'assignedAgent'])
            ->when($this->filter === 'mine', fn ($q) => $q->where('assigned_agent_id', auth()->id()))
            ->when($this->filter === 'unassigned', fn ($q) => $q->whereNull('assigned_agent_id'))
            ->when($this->filter === 'bot_paused', fn ($q) => $q->where('bot_paused', true))
            ->when($this->search !== '', function ($q) {
                $term = '%' . $this->search . '%';
                $q->whereHas('contact', fn ($c) => $c->where('name', 'like', $term)->orWhere('phone_e164', 'like', $term));
            })
            ->latest('last_message_at')
            ->limit(50)
            ->get();

        $activeConversation = $this->selectedConversationId
            ? Conversation::forTenant($tenant)->with(['contact', 'assignedAgent', 'wabaAccount'])->find($this->selectedConversationId)
            : null;

        $messages = $activeConversation
            ? Message::forTenant($tenant)->where('conversation_id', $activeConversation->id)->orderBy('id')->get()
            : collect();

        $cannedQuery = str_starts_with($this->replyText, '/') ? ltrim($this->replyText, '/') : null;
        $cannedResponses = CannedResponse::forTenant($tenant)
            ->when($cannedQuery !== null && $cannedQuery !== '', fn ($q) => $q->where('shortcut', 'like', $cannedQuery . '%'))
            ->orderBy('shortcut')
            ->get();

        return view('livewire.modules.shared-inbox', [
            'conversations' => $conversations,
            'activeConversation' => $activeConversation,
            'messages' => $messages,
            'cannedResponses' => $cannedResponses,
            'showCannedSuggestions' => str_starts_with($this->replyText, '/'),
            'templates' => WhatsAppTemplate::forTenant($tenant)->where('status', 'APPROVED')->get(),
        ])->layoutData(['header' => 'Shared Team Inbox']);
    }
}
