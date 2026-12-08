<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Running = 'running';
    case Paused = 'paused';
    case PausedLowBalance = 'paused_low_balance';
    case PausedQualityDrop = 'paused_quality_drop';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Scheduled => 'Scheduled',
            self::Running => 'Running',
            self::Paused => 'Paused',
            self::PausedLowBalance => 'Paused · Low Balance',
            self::PausedQualityDrop => 'Paused · Quality Drop',
            self::Completed => 'Completed',
        };
    }

    public function isPaused(): bool
    {
        return in_array($this, [
            self::Paused,
            self::PausedLowBalance,
            self::PausedQualityDrop,
        ], true);
    }
}
