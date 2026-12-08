<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Tenant;
use App\Services\Contacts\PhoneNormalizer;
use App\Services\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use ZipArchive;

class ImportContactsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<int, string>  $defaultTags
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly string $storagePath,
        public readonly string $defaultCountryCode = '1',
        public readonly array $defaultTags = [],
        public readonly ?int $wabaAccountId = null,
    ) {}

    public function handle(PhoneNormalizer $normalizer, TenantContext $tenantContext): void
    {
        $tenant = Tenant::find($this->tenantId);
        if (! $tenant) {
            return;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($this->storagePath)) {
            return;
        }

        try {
            $fullPath = $disk->path($this->storagePath);
            $rows = str_ends_with(strtolower($this->storagePath), '.xlsx')
                ? $this->parseXlsx($fullPath)
                : $this->parseCsv($fullPath);

            if ($rows === []) {
                return;
            }

            $headers = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows));

            $tenantContext->runFor($tenant, function () use ($rows, $headers, $normalizer): void {
                foreach ($rows as $row) {
                    $assoc = [];
                    foreach ($headers as $idx => $col) {
                        if ($col !== '') {
                            $assoc[$col] = isset($row[$idx]) ? trim((string) $row[$idx]) : null;
                        }
                    }

                    $rawPhone = $assoc['phone'] ?? $assoc['phone_e164'] ?? $assoc['mobile'] ?? $assoc['wa_id'] ?? '';
                    $e164 = $normalizer->toE164((string) $rawPhone, $this->defaultCountryCode);

                    if ($e164 === null) {
                        continue;
                    }

                    $waId = $normalizer->toWaId($e164);
                    $rowTags = ! empty($assoc['tags'])
                        ? array_values(array_filter(array_map('trim', explode(',', $assoc['tags']))))
                        : [];
                    $tags = array_values(array_unique(array_merge($this->defaultTags, $rowTags)));

                    $attributes = array_diff_key($assoc, array_flip(['phone', 'phone_e164', 'mobile', 'wa_id', 'name', 'tags']));

                    $existing = Contact::where('wa_id', $waId)->first();
                    $mergedTags = array_values(array_unique(array_merge($existing?->tags_json ?? [], $tags)));
                    $mergedAttrs = array_merge($existing?->attributes_json ?? [], array_filter($attributes, fn ($v) => $v !== null && $v !== ''));

                    Contact::updateOrCreate(
                        ['tenant_id' => $this->tenantId, 'wa_id' => $waId],
                        [
                            'waba_account_id' => $this->wabaAccountId ?? $existing?->waba_account_id,
                            'phone' => $waId,
                            'phone_e164' => $e164,
                            'name' => $assoc['name'] ?? $existing?->name,
                            'tags_json' => $mergedTags !== [] ? $mergedTags : null,
                            'attributes_json' => $mergedAttrs !== [] ? $mergedAttrs : null,
                        ]
                    );
                }
            });
        } finally {
            $disk->delete($this->storagePath);
        }
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    private function parseCsv(string $path): array
    {
        $rows = [];
        if (($handle = fopen($path, 'r')) !== false) {
            while (($data = fgetcsv($handle)) !== false) {
                $rows[] = $data;
            }
            fclose($handle);
        }

        return $rows;
    }

    /**
     * Minimal zero-dependency XLSX reader for single-sheet contact imports.
     *
     * @return array<int, array<int, string|null>>
     */
    private function parseXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }

        $sharedStrings = [];
        if (($ssXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $xml = new SimpleXMLElement($ssXml);
            foreach ($xml->si as $si) {
                $sharedStrings[] = (string) ($si->t ?? '');
            }
        }

        $rows = [];
        if (($sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml')) !== false) {
            $xml = new SimpleXMLElement($sheetXml);
            foreach ($xml->sheetData->row as $row) {
                $r = [];
                foreach ($row->c as $cell) {
                    $type = (string) $cell['t'];
                    $val = (string) $cell->v;
                    $r[] = $type === 's' ? ($sharedStrings[(int) $val] ?? '') : $val;
                }
                $rows[] = $r;
            }
        }

        $zip->close();

        return $rows;
    }
}
