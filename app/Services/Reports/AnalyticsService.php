<?php

namespace App\Services\Reports;

use App\Models\CampaignMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Scopes\TenantScope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function buildSummary(int $tenantId, ?int $wabaAccountId, Carbon $from, Carbon $to): array
    {
        $cmBase = CampaignMessage::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$from, $to])
            ->when($wabaAccountId, fn ($q) => $q->where('waba_account_id', $wabaAccountId));

        $msgBase = Message::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$from, $to])
            ->when($wabaAccountId, fn ($q) => $q->where('waba_account_id', $wabaAccountId));

        $funnel = [
            'queued' => (clone $cmBase)->count(),
            'sent' => (clone $cmBase)->whereNotNull('sent_at')->count(),
            'delivered' => (clone $cmBase)->whereNotNull('delivered_at')->count(),
            'read' => (clone $cmBase)->whereNotNull('read_at')->count(),
            'replied' => (clone $msgBase)->where('direction', 'inbound')->count(),
            'failed' => (clone $cmBase)->where('status', 'failed')->count(),
        ];

        $channelSplit = [
            'mobile_app_free_echoes' => (clone $msgBase)->where('origin', 'mobile_app')->count(),
            'cloud_api' => (clone $msgBase)->whereIn('origin', [
                'cloud_api',
                'cloud_api_agent',
                'cloud_api_bot',
                'cloud_api_campaign',
            ])->count(),
        ];

        $errorBreakdown = (clone $cmBase)
            ->where('status', 'failed')
            ->whereNotNull('error_code')
            ->select('error_code', DB::raw('MAX(error_message) as error_message'), DB::raw('COUNT(*) as total'))
            ->groupBy('error_code')
            ->orderByDesc('total')
            ->get()
            ->toArray();

        $sla = $this->computeSlaMetrics($tenantId, $wabaAccountId, $from, $to);

        return [
            'funnel' => $funnel,
            'channel_split' => $channelSplit,
            'error_breakdown' => $errorBreakdown,
            'sla' => $sla,
        ];
    }

    /**
     * @return array{avg_frt_seconds: int|null, avg_resolution_seconds: int|null}
     */
    private function computeSlaMetrics(int $tenantId, ?int $wabaAccountId, Carbon $from, Carbon $to): array
    {
        $conversations = Conversation::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$from, $to])
            ->when($wabaAccountId, fn ($q) => $q->where('waba_account_id', $wabaAccountId))
            ->get(['id', 'status', 'created_at', 'last_message_at']);

        $frtSamples = [];
        $resSamples = [];

        foreach ($conversations as $conv) {
            $firstInbound = Message::withoutGlobalScope(TenantScope::class)
                ->where('conversation_id', $conv->id)
                ->where('direction', 'inbound')
                ->orderBy('id')
                ->first(['sent_at', 'created_at']);

            if ($firstInbound) {
                $firstAgent = Message::withoutGlobalScope(TenantScope::class)
                    ->where('conversation_id', $conv->id)
                    ->where('origin', 'cloud_api_agent')
                    ->orderBy('id')
                    ->first(['sent_at', 'created_at']);

                if ($firstAgent) {
                    $inAt = $firstInbound->sent_at ?? $firstInbound->created_at;
                    $outAt = $firstAgent->sent_at ?? $firstAgent->created_at;
                    if ($inAt && $outAt && $outAt->greaterThanOrEqualTo($inAt)) {
                        $frtSamples[] = (int) $inAt->diffInSeconds($outAt);
                    }
                }
            }

            if (in_array($conv->status, ['resolved', 'closed'], true) && $conv->last_message_at && $conv->created_at) {
                $resSamples[] = (int) $conv->created_at->diffInSeconds($conv->last_message_at);
            }
        }

        return [
            'avg_frt_seconds' => $frtSamples !== [] ? (int) round(array_sum($frtSamples) / count($frtSamples)) : null,
            'avg_resolution_seconds' => $resSamples !== [] ? (int) round(array_sum($resSamples) / count($resSamples)) : null,
        ];
    }
}
