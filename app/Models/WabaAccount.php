<?php

namespace App\Models;

use App\Enums\HistorySyncStatus;
use App\Enums\WabaConnectionMode;
use App\Enums\WabaQualityRating;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WabaAccount extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'connection_mode',
        'waba_id',
        'phone_number_id',
        'display_phone',
        'access_token',
        'webhook_verify_token',
        'quality_rating',
        'messaging_tier',
        'history_sync_status',
        'history_sync_progress',
        'last_app_echo_at',
        'coexistence_alert_day10_sent_at',
        'coexistence_alert_day13_sent_at',
        'is_active',
        'token_expired',
        'token_expired_at',
    ];

    protected $hidden = [
        'access_token',
        'webhook_verify_token',
    ];

    protected function casts(): array
    {
        return [
            'connection_mode' => WabaConnectionMode::class,
            'quality_rating' => WabaQualityRating::class,
            'history_sync_status' => HistorySyncStatus::class,
            'access_token' => 'encrypted',
            'webhook_verify_token' => 'encrypted',
            'history_sync_progress' => 'integer',
            'last_app_echo_at' => 'datetime',
            'coexistence_alert_day10_sent_at' => 'datetime',
            'coexistence_alert_day13_sent_at' => 'datetime',
            'is_active' => 'boolean',
            'token_expired' => 'boolean',
            'token_expired_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (WabaAccount $account): void {
            if (empty($account->webhook_verify_token)) {
                $account->webhook_verify_token = Str::random(40);
            }
        });
    }

    public function isCoexistence(): bool
    {
        return $this->connection_mode === WabaConnectionMode::TechProviderCoexistence;
    }

    public function isTechProvider(): bool
    {
        return $this->connection_mode?->isTechProvider() ?? false;
    }

    public function webhookUrl(): string
    {
        return route('webhooks.whatsapp', ['wabaAccount' => $this->id]);
    }

    public function daysSinceLastEcho(): ?int
    {
        $reference = $this->last_app_echo_at ?? $this->created_at;

        if (! $reference) {
            return null;
        }

        return (int) $reference->diffInDays(now());
    }
}
