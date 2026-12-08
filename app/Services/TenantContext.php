<?php

namespace App\Services;

use App\Models\Tenant;
use Closure;

class TenantContext
{
    private ?Tenant $tenant = null;

    private ?int $wabaAccountId = null;

    public function setWabaAccountId(?int $wabaAccountId): void
    {
        $this->wabaAccountId = $wabaAccountId;
    }

    public function wabaAccountId(): ?int
    {
        return $this->wabaAccountId;
    }

    public function setTenant(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function getTenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    /**
     * Execute a callback with a specific tenant bound, restoring the previous tenant afterwards.
     */
    public function runFor(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }

    /**
     * Execute a callback without any tenant scope bound, restoring the previous tenant afterwards.
     */
    public function runWithoutTenant(Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = null;

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }
}
