<?php

namespace App\Notifications;

use App\Models\WabaAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QualityRedAlertNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly WabaAccount $account,
        public readonly int $pausedCampaignsCount,
        public readonly string $reason = 'Quality rating dropped to RED',
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $phone = $this->account->display_phone ?? $this->account->phone_number_id;

        return (new MailMessage)
            ->subject("URGENT: Quality Rating RED — {$phone}")
            ->line("Your WhatsApp Business number ({$phone}) quality rating has dropped to RED ({$this->reason}).")
            ->line("To protect your number from suspension, PulseWA automatically paused {$this->pausedCampaignsCount} running campaign(s).")
            ->action('Review WhatsApp Health', url('/settings/whatsapp'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'waba_account_id' => $this->account->id,
            'paused_campaigns_count' => $this->pausedCampaignsCount,
            'reason' => $this->reason,
        ];
    }
}
