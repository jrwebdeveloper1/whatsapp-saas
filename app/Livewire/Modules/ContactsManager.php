<?php

namespace App\Livewire\Modules;

use App\Jobs\ImportContactsJob;
use App\Models\Contact;
use App\Models\ContactSegment;
use App\Services\Contacts\ContactComplianceService;
use App\Services\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
#[Title('Contacts & Segments — PulseWA')]
class ContactsManager extends Component
{
    use WithFileUploads;

    public string $activeTab = 'contacts';

    public string $search = '';

    public string $optInFilter = 'all';

    // Segment builder
    public string $segmentName = '';

    public string $segmentTag = '';

    public string $segmentOptedIn = 'all';

    // CSV/Excel importer
    public $importFile = null;

    public string $defaultCountryCode = '1';

    public string $defaultTags = '';

    public function exportJson(int $contactId, TenantContext $tenantContext, ContactComplianceService $compliance): StreamedResponse
    {
        $contact = Contact::forTenant($tenantContext->getTenant())->findOrFail($contactId);
        $payload = json_encode($compliance->exportContactData($contact), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return response()->streamDownload(function () use ($payload): void {
            echo $payload;
        }, "contact-{$contact->id}-export.json", ['Content-Type' => 'application/json']);
    }

    public function exportCsv(int $contactId, TenantContext $tenantContext, ContactComplianceService $compliance): StreamedResponse
    {
        $contact = Contact::forTenant($tenantContext->getTenant())->findOrFail($contactId);
        $csv = $compliance->exportAsCsv($contact);

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, "contact-{$contact->id}-export.csv", ['Content-Type' => 'text/csv']);
    }

    public function anonymizeContact(int $contactId, TenantContext $tenantContext, ContactComplianceService $compliance): void
    {
        $contact = Contact::forTenant($tenantContext->getTenant())->findOrFail($contactId);
        $compliance->anonymizeContact($contact, auth()->user());

        $this->dispatch('toast', [
            'title' => 'Contact anonymized',
            'message' => 'PII wiped per DPDP/GDPR while preserving aggregate counts.',
            'type' => 'success',
        ]);
    }

    public function createSegment(TenantContext $tenantContext): void
    {
        $this->validate([
            'segmentName' => ['required', 'string', 'max:100'],
        ]);

        $tenant = $tenantContext->getTenant();
        $rules = array_filter([
            'tag' => trim($this->segmentTag) ?: null,
            'opted_in' => $this->segmentOptedIn === 'all' ? null : ($this->segmentOptedIn === '1'),
        ], fn ($v) => $v !== null);

        $segment = new ContactSegment([
            'tenant_id' => $tenant->id,
            'name' => trim($this->segmentName),
            'rules_json' => $rules,
        ]);

        $count = $segment->applyToQuery(Contact::forTenant($tenant))->count();
        $segment->cached_count = $count;
        $segment->save();

        $this->reset(['segmentName', 'segmentTag']);
        $this->segmentOptedIn = 'all';

        $this->dispatch('toast', [
            'title' => 'Segment created',
            'message' => "Matched {$count} contact(s).",
            'type' => 'success',
        ]);
    }

    public function queueImport(TenantContext $tenantContext): void
    {
        $this->validate([
            'importFile' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            'defaultCountryCode' => ['required', 'string', 'max:5'],
        ]);

        $tenant = $tenantContext->getTenant();
        $path = $this->importFile->store("imports/{$tenant->id}", 'local');
        $tags = array_values(array_filter(array_map('trim', explode(',', $this->defaultTags))));

        ImportContactsJob::dispatch(
            tenantId: $tenant->id,
            storagePath: $path,
            defaultCountryCode: ltrim($this->defaultCountryCode, '+'),
            defaultTags: $tags,
        );

        $this->reset(['importFile', 'defaultTags']);

        $this->dispatch('toast', [
            'title' => 'Import queued',
            'message' => 'Contacts are being normalized to E.164 and imported in the background.',
            'type' => 'success',
        ]);
    }

    public function render(TenantContext $tenantContext)
    {
        $tenant = $tenantContext->getTenant();

        $contacts = Contact::forTenant($tenant)
            ->when($this->search !== '', function ($q) {
                $term = '%' . $this->search . '%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)
                    ->orWhere('phone_e164', 'like', $term)
                    ->orWhere('wa_id', 'like', $term));
            })
            ->when($this->optInFilter !== 'all', fn ($q) => $q->where('opted_in', $this->optInFilter === '1'))
            ->latest('id')
            ->limit(50)
            ->get();

        $segments = ContactSegment::forTenant($tenant)->latest('id')->get();

        return view('livewire.modules.contacts-manager', [
            'contacts' => $contacts,
            'segments' => $segments,
        ])->layoutData(['header' => 'Contacts & Segments']);
    }
}
