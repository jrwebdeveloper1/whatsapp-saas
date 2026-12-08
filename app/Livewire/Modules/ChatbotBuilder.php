<?php

namespace App\Livewire\Modules;

use App\Models\ChatbotFlow;
use App\Models\WabaAccount;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Chatbot Flow Builder — PulseWA')]
class ChatbotBuilder extends Component
{
    public ?int $wabaAccountId = null;

    public ?int $editingFlowId = null;

    public string $name = 'Welcome Flow';

    public string $triggerType = 'keyword';

    public string $triggerValue = 'hi';

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $nodes = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $edges = [];

    public function mount(TenantContext $tenantContext): void
    {
        $tenant = $tenantContext->getTenant();
        $first = $tenant ? WabaAccount::forTenant($tenant)->where('is_active', true)->first() : null;
        $this->wabaAccountId = $first?->id;

        $this->nodes = [
            ['id' => 'node_1', 'type' => 'trigger', 'x' => 40, 'y' => 60, 'data' => ['label' => 'Trigger']],
            ['id' => 'node_2', 'type' => 'text_media', 'x' => 300, 'y' => 60, 'data' => ['text' => 'Hi! How can we help today?']],
        ];
        $this->edges = [
            ['source' => 'node_1', 'target' => 'node_2'],
        ];
    }

    public function addNode(string $type, TenantContext $tenantContext, ModuleManager $moduleManager): void
    {
        $tenant = $tenantContext->getTenant();

        if (in_array($type, ['whatsapp_flow', 'product_catalog'], true) && ! $moduleManager->isEnabled('flows_commerce', $tenant)) {
            $this->dispatch('toast', ['title' => 'Module disabled', 'message' => 'Enable Flows & Commerce to use this node.', 'type' => 'warning']);

            return;
        }

        if ($type === 'ai_rag_reply' && ! $moduleManager->isEnabled('ai_assistant', $tenant)) {
            $this->dispatch('toast', ['title' => 'Module disabled', 'message' => 'Enable AI Reply Assistant to use this node.', 'type' => 'warning']);

            return;
        }

        $id = 'node_' . (count($this->nodes) + 1);
        $prevId = $this->nodes !== [] ? $this->nodes[count($this->nodes) - 1]['id'] : null;

        $data = match ($type) {
            'text_media' => ['text' => 'Reply text...'],
            'interactive_buttons' => ['text' => 'Pick an option:', 'buttons' => [['id' => 'opt_1', 'title' => 'Support']]],
            'list_menu' => ['text' => 'Browse options:', 'button_label' => 'Menu', 'rows' => [['id' => 'row_1', 'title' => 'Pricing']]],
            'conditional' => ['value' => 'pricing'],
            'http_api_call' => ['method' => 'GET', 'url' => 'https://api.example.com/status'],
            'human_handoff' => ['text' => 'Connecting you to an agent...'],
            'whatsapp_flow' => ['text' => 'Complete our WhatsApp Flow'],
            'product_catalog' => ['text' => 'Browse our Product Catalog'],
            'ai_rag_reply' => ['system_prompt' => 'Helpful support agent', 'fallback_reply' => 'AI Reply'],
            default => [],
        };

        $this->nodes[] = [
            'id' => $id,
            'type' => $type,
            'x' => 40 + (count($this->nodes) * 220),
            'y' => 60 + ((count($this->nodes) % 2) * 90),
            'data' => $data,
        ];

        if ($prevId !== null) {
            $this->edges[] = ['source' => $prevId, 'target' => $id];
        }
    }

    public function saveFlow(TenantContext $tenantContext): void
    {
        $this->validate([
            'wabaAccountId' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'triggerType' => ['required', 'in:keyword,regex,ctwa_ad'],
        ]);

        $tenant = $tenantContext->getTenant();
        $account = WabaAccount::forTenant($tenant)->findOrFail($this->wabaAccountId);

        $flow = ChatbotFlow::updateOrCreate(
            ['id' => $this->editingFlowId, 'tenant_id' => $tenant->id],
            [
                'waba_account_id' => $account->id,
                'name' => trim($this->name),
                'trigger_type' => $this->triggerType,
                'trigger_value' => trim($this->triggerValue),
                'nodes_json' => $this->nodes,
                'edges_json' => $this->edges,
                'is_active' => true,
            ]
        );

        $this->editingFlowId = $flow->id;

        $this->dispatch('toast', [
            'title' => 'Chatbot flow saved',
            'message' => "{$flow->name} is active for {$account->phone_number_id}.",
            'type' => 'success',
        ]);
    }

    public function render(TenantContext $tenantContext, ModuleManager $moduleManager)
    {
        $tenant = $tenantContext->getTenant();

        return view('livewire.modules.chatbot-builder', [
            'accounts' => WabaAccount::forTenant($tenant)->where('is_active', true)->get(),
            'flows' => ChatbotFlow::forTenant($tenant)->with('wabaAccount')->latest('id')->get(),
            'flowsCommerceEnabled' => $moduleManager->isEnabled('flows_commerce', $tenant),
            'aiAssistantEnabled' => $moduleManager->isEnabled('ai_assistant', $tenant),
        ])->layoutData(['header' => 'Chatbot Flow Builder']);
    }
}
