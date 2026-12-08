<?php

namespace App\Jobs;

use App\Services\Reports\AnalyticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ExportReportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $tenantId,
        public readonly ?int $wabaAccountId,
        public readonly string $fromDate,
        public readonly string $toDate,
        public readonly string $format = 'csv', // csv | pdf
    ) {}

    public function handle(AnalyticsService $analytics): string
    {
        $from = Carbon::parse($this->fromDate)->startOfDay();
        $to = Carbon::parse($this->toDate)->endOfDay();
        $summary = $analytics->buildSummary($this->tenantId, $this->wabaAccountId, $from, $to);

        $filename = 'report-' . now()->format('YmdHis') . '.' . ($this->format === 'pdf' ? 'pdf' : 'csv');
        $path = "reports/{$this->tenantId}/{$filename}";

        if ($this->format === 'pdf') {
            $pdf = Pdf::loadView('pdf.report', [
                'summary' => $summary,
                'from' => $this->fromDate,
                'to' => $this->toDate,
            ]);
            Storage::disk('local')->put($path, $pdf->output());

            return $path;
        }

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['Metric', 'Value']);
        foreach ($summary['funnel'] as $k => $v) {
            fputcsv($handle, ["funnel.{$k}", $v]);
        }
        foreach ($summary['channel_split'] as $k => $v) {
            fputcsv($handle, ["channel.{$k}", $v]);
        }
        fputcsv($handle, ['sla.avg_frt_seconds', $summary['sla']['avg_frt_seconds'] ?? '']);
        fputcsv($handle, ['sla.avg_resolution_seconds', $summary['sla']['avg_resolution_seconds'] ?? '']);
        rewind($handle);
        Storage::disk('local')->put($path, stream_get_contents($handle) ?: '');
        fclose($handle);

        return $path;
    }
}
