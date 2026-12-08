<?php

namespace App\Livewire\Modules;

use App\Jobs\ExportReportJob;
use App\Models\WabaAccount;
use App\Services\Reports\AnalyticsService;
use App\Services\TenantContext;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Analytics & Reports — PulseWA')]
class ReportsDashboard extends Component
{
    public string $startDate = '';

    public string $endDate = '';

    public ?int $wabaAccountId = null;

    public function mount(): void
    {
        $this->startDate = now()->subDays(30)->format('Y-m-d');
        $this->endDate = now()->format('Y-m-d');
    }

    public function queueExport(string $format, TenantContext $tenantContext): void
    {
        $tenant = $tenantContext->getTenant();
        ExportReportJob::dispatch(
            $tenant->id,
            $this->wabaAccountId ?: null,
            $this->startDate,
            $this->endDate,
            $format
        );

        $this->dispatch('toast', [
            'title' => 'Export queued',
            'message' => strtoupper($format) . ' report export has been queued.',
            'type' => 'success',
        ]);
    }

    public function render(TenantContext $tenantContext, AnalyticsService $analytics)
    {
        $tenant = $tenantContext->getTenant();
        $from = Carbon::parse($this->startDate ?: now()->subDays(30))->startOfDay();
        $to = Carbon::parse($this->endDate ?: now())->endOfDay();

        $summary = $analytics->buildSummary($tenant->id, $this->wabaAccountId ?: null, $from, $to);

        return view('livewire.modules.reports-dashboard', [
            'accounts' => WabaAccount::forTenant($tenant)->get(),
            'summary' => $summary,
        ])->layoutData(['header' => 'Analytics & Reports']);
    }
}
