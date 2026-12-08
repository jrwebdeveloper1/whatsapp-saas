<?php

namespace App\Notifications;

use App\Models\WabaAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CoexistenceHeartbeatAlert extends Notification
{
    use Queueable;

    public function __construct(
        public readonly WabaAccount $account,
        public readonly int $day,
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
        $urgency = $this->day >= 13
            ? 'URGENT (Day 13): Coexistence link expires in 24 hours'
            : 'Warning (Day 10): WhatsApp Business App activity required';

        return (new MailMessage)
            ->subject("{$urgency} — {$phone}")
            ->line("Your WhatsApp Coexistence number ({$phone}) has not recorded an app echo in {$this->day} days.")
            ->line('Meta automatically disconnects Coexistence links after 14 days without WhatsApp Business mobile app activity.')
            ->line('Open the WhatsApp Business mobile app on your phone to refresh the link, or graduate the number to Full Cloud API in Workspace Settings.')
            ->action('Manage WhatsApp Connection', url('/settings/whatsapp'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'waba_account_id' => $this->account->id,
            'phone_number_id' => $this->account->phone_number_id,
            'day' => $this->day,
        ];
    }
}
