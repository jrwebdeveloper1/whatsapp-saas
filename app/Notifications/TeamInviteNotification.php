<?php

namespace App\Notifications;

use App\Models\TeamInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class TeamInviteNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly TeamInvitation $invitation,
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
        $url = URL::temporarySignedRoute(
            'invitations.accept',
            $this->invitation->expires_at,
            ['token' => $this->invitation->token]
        );

        return (new MailMessage)
            ->subject('You have been invited to PulseWA')
            ->line("You were invited to join workspace as {$this->invitation->role}.")
            ->action('Accept Invitation', $url)
            ->line('This invitation link expires on ' . $this->invitation->expires_at->toDayDateTimeString() . '.');
    }
}
