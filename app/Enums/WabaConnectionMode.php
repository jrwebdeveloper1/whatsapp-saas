<?php

namespace App\Enums;

enum WabaConnectionMode: string
{
    case TechProviderCoexistence = 'tech_provider_coexistence';
    case TechProviderCloudApi = 'tech_provider_cloud_api';
    case DirectCloudApi = 'direct_cloud_api';

    public function label(): string
    {
        return match ($this) {
            self::TechProviderCoexistence => 'Tech Provider · Coexistence',
            self::TechProviderCloudApi => 'Tech Provider · Cloud API',
            self::DirectCloudApi => 'Direct Cloud API',
        };
    }

    public function isCoexistence(): bool
    {
        return $this === self::TechProviderCoexistence;
    }

    public function isTechProvider(): bool
    {
        return $this === self::TechProviderCoexistence || $this === self::TechProviderCloudApi;
    }
}
