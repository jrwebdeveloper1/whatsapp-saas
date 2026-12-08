<?php

namespace App\Enums;

enum WabaQualityRating: string
{
    case Green = 'GREEN';
    case Yellow = 'YELLOW';
    case Red = 'RED';

    public function label(): string
    {
        return match ($this) {
            self::Green => 'High (GREEN)',
            self::Yellow => 'Medium (YELLOW)',
            self::Red => 'Low (RED)',
        };
    }
}
