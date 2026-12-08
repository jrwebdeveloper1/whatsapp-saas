<?php

namespace App\Livewire\SuperAdmin;

use App\Models\PricingRate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Rate-Card Manager — Super Admin')]
class RateCardManager extends Component
{
    public string $countryCode = 'IN';

    public string $category = 'marketing';

    public string $currency = 'INR';

    public int $metaCostCents = 78;

    public int $saasMarkupCents = 12;

    public function saveRate(): void
    {
        $this->validate([
            'countryCode' => ['required', 'string', 'max:8'],
            'category' => ['required', 'in:marketing,utility,authentication,service,meta_business_agent'],
            'currency' => ['required', 'in:INR,USD'],
            'metaCostCents' => ['required', 'integer', 'min:0'],
            'saasMarkupCents' => ['required', 'integer', 'min:0'],
        ]);

        PricingRate::updateOrCreate(
            [
                'country_code' => strtoupper(trim($this->countryCode)),
                'category' => $this->category,
                'currency' => $this->currency,
            ],
            [
                'meta_cost_cents' => $this->metaCostCents,
                'saas_markup_cents' => $this->saasMarkupCents,
                'is_active' => true,
            ]
        );

        $this->dispatch('toast', ['title' => 'Rate saved', 'message' => 'Pricing rate card updated.', 'type' => 'success']);
    }

    public function render()
    {
        return view('livewire.super-admin.rate-card-manager', [
            'rates' => PricingRate::orderBy('country_code')->orderBy('category')->get(),
        ])->layoutData(['header' => 'Super Admin · Rate-Card Manager']);
    }
}
