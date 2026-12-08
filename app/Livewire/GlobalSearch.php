<?php

namespace App\Livewire;

use App\Models\Contact;
use App\Models\Message;
use App\Models\WhatsAppTemplate;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class GlobalSearch extends Component
{
    public string $query = '';

    public function render(TenantContext $tenantContext)
    {
        $tenant = $tenantContext->getTenant();
        $term = trim($this->query);

        $contacts = collect();
        $messages = collect();
        $templates = collect();

        if ($tenant && strlen($term) >= 2) {
            $like = '%' . $term . '%';

            $contacts = Contact::forTenant($tenant)
                ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone_e164', 'like', $like))
                ->limit(5)
                ->get(['id', 'name', 'phone_e164']);

            $msgQuery = Message::forTenant($tenant);
            if (DB::getDriverName() === 'mysql') {
                $msgQuery->whereRaw('MATCH(body) AGAINST(? IN BOOLEAN MODE)', [$term . '*']);
            } else {
                $msgQuery->where('body', 'like', $like);
            }
            $messages = $msgQuery->limit(5)->get(['id', 'conversation_id', 'body', 'origin']);

            $templates = WhatsAppTemplate::forTenant($tenant)
                ->where('name', 'like', $like)
                ->limit(5)
                ->get(['id', 'name', 'status']);
        }

        return view('livewire.global-search', [
            'contacts' => $contacts,
            'messages' => $messages,
            'templates' => $templates,
        ]);
    }
}
