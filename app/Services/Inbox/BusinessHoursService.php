<?php

namespace App\Services\Inbox;

use App\Models\Tenant;
use Carbon\Carbon;

class BusinessHoursService
{
    public function isWithinBusinessHours(Tenant $tenant, ?Carbon $at = null): bool
    {
        $config = $tenant->settings_json['business_hours'] ?? null;

        if (! is_array($config) || empty($config['enabled'])) {
            return true;
        }

        $tz = $config['timezone'] ?? 'UTC';
        $now = ($at ?? now())->copy()->setTimezone($tz);

        if (! empty($config['days']) && is_array($config['days'])) {
            $dayName = strtolower($now->format('D'));
            if (! in_array($dayName, array_map('strtolower', $config['days']), true)) {
                return false;
            }
        }

        $start = $config['start'] ?? '09:00';
        $end = $config['end'] ?? '18:00';
        $currentHm = $now->format('H:i');

        return $currentHm >= $start && $currentHm <= $end;
    }

    public function awayMessage(Tenant $tenant): string
    {
        return (string) ($tenant->settings_json['business_hours']['away_message']
            ?? 'Thanks for your message! We are currently outside business hours and will reply as soon as we are back.');
    }
}
