<?php

namespace App\Services\Contacts;

use App\Models\Contact;
use App\Models\Message;
use App\Models\User;
use App\Services\AuditLogger;

class ContactComplianceService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Export all DPDP/GDPR data held for a contact.
     *
     * @return array<string, mixed>
     */
    public function exportContactData(Contact $contact): array
    {
        $conversations = $contact->conversations()->get(['id', 'status', 'last_message_at', 'free_entry_point_until']);
        $messages = Message::where('contact_id', $contact->id)
            ->orderBy('id')
            ->get(['id', 'direction', 'origin', 'type', 'body', 'status', 'is_billable', 'sent_at', 'created_at']);

        return [
            'exported_at' => now()->toIso8601String(),
            'tenant_id' => $contact->tenant_id,
            'contact' => [
                'id' => $contact->id,
                'wa_id' => $contact->wa_id,
                'phone_e164' => $contact->phone_e164,
                'name' => $contact->name,
                'profile_name' => $contact->profile_name,
                'attributes' => $contact->attributes_json ?? [],
                'tags' => $contact->tags_json ?? [],
                'opted_in' => $contact->opted_in,
                'opted_out_at' => $contact->opted_out_at?->toIso8601String(),
                'last_inbound_at' => $contact->last_inbound_at?->toIso8601String(),
                'created_at' => $contact->created_at?->toIso8601String(),
            ],
            'conversations_count' => $conversations->count(),
            'messages_count' => $messages->count(),
            'conversations' => $conversations->toArray(),
            'messages' => $messages->toArray(),
        ];
    }

    public function exportAsCsv(Contact $contact): string
    {
        $data = $this->exportContactData($contact);
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, ['record_type', 'id', 'wa_id_or_direction', 'phone_e164_or_type', 'name_or_body', 'status', 'timestamp']);
        fputcsv($handle, [
            'contact',
            $data['contact']['id'],
            $data['contact']['wa_id'],
            $data['contact']['phone_e164'],
            $data['contact']['name'],
            $data['contact']['opted_in'] ? 'opted_in' : 'opted_out',
            $data['contact']['created_at'],
        ]);

        foreach ($data['messages'] as $msg) {
            fputcsv($handle, [
                'message',
                $msg['id'],
                $msg['direction'],
                $msg['type'],
                $msg['body'],
                $msg['status'],
                $msg['sent_at'] ?? $msg['created_at'],
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv ?: '';
    }

    /**
     * Anonymize / Forget a contact per DPDP/GDPR while preserving anonymized aggregate/billing counts.
     */
    public function anonymizeContact(Contact $contact, ?User $actor = null): Contact
    {
        $anonymizedWaId = 'anon_' . substr(hash('sha256', $contact->id . '|' . $contact->wa_id . '|' . now()->timestamp), 0, 24);

        $contact->forceFill([
            'wa_id' => $anonymizedWaId,
            'phone' => null,
            'phone_e164' => null,
            'name' => 'Anonymized Contact',
            'profile_name' => null,
            'attributes_json' => null,
            'tags_json' => null,
            'opted_in' => false,
            'opted_out_at' => $contact->opted_out_at ?? now(),
            'anonymized_at' => now(),
        ])->save();

        // Scrub PII from messages while retaining rows for aggregate/billing metrics
        Message::where('contact_id', $contact->id)->update([
            'body' => null,
            'payload_json' => null,
            'referral_json' => null,
        ]);

        $this->auditLogger->log(
            action: 'contact.anonymized',
            auditable: $contact,
            metadata: ['anonymized_wa_id' => $anonymizedWaId],
            tenantId: $contact->tenant_id,
            userId: $actor?->id,
        );

        return $contact->fresh();
    }
}
