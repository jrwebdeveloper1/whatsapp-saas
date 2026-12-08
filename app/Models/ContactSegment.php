<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ContactSegment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'rules_json',
        'cached_count',
    ];

    protected function casts(): array
    {
        return [
            'rules_json' => 'array',
            'cached_count' => 'integer',
        ];
    }

    /**
     * Apply segment rules to a Contact query builder.
     */
    public function applyToQuery(Builder $query): Builder
    {
        $rules = $this->rules_json ?? [];

        if (isset($rules['opted_in'])) {
            $query->where('opted_in', (bool) $rules['opted_in']);
        }

        if (! empty($rules['tag'])) {
            $query->whereJsonContains('tags_json', $rules['tag']);
        }

        if (! empty($rules['search'])) {
            $term = '%' . $rules['search'] . '%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('name', 'like', $term)
                    ->orWhere('phone_e164', 'like', $term)
                    ->orWhere('wa_id', 'like', $term);
            });
        }

        return $query;
    }
}
