<?php

namespace App\Livewire\Modules;

use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ModulePlaceholder extends Component
{
    public string $moduleKey;

    public function mount(string $moduleKey): void
    {
        $this->moduleKey = $moduleKey;
    }

    public function render()
    {
        $meta = config("modules.{$this->moduleKey}", [
            'name' => ucfirst(str_replace('_', ' ', $this->moduleKey)),
            'description' => 'Module workspace.',
            'category' => 'core',
        ]);

        return view('livewire.modules.module-placeholder', [
            'meta' => $meta,
        ])->layoutData([
            'header' => $meta['name'],
            'title' => $meta['name'] . ' — PulseWA',
        ]);
    }
}
