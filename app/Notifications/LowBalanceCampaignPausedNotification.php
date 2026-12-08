<?php

namespace App\Notifications;

use App\Models\Campaign;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LowBalanceCampaignPausedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Campaign $campaign,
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
        return (new MailMessage)
            ->subject("Campaign Paused (Low Wallet Balance) — {$this->campaign->name}")
            ->line("Your campaign \"{$this->campaign->name}\" was automatically paused because your workspace wallet balance reached zero.")
            ->line('Top up your wallet in Billing & Invoicing to resume remaining deliveries.')
            ->action('Manage Campaigns', url('/m/campaigns'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'campaign_id' => $this->campaign->id,
            'campaign_name' => $this->campaign->name,
        ];
    }
}
