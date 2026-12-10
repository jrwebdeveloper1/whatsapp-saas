<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class TenantWelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $role = 'tenant_owner',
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
        $setupUrl = URL::temporarySignedRoute(
            'password.setup',
            now()->addHours(48),
            ['user' => $notifiable->id]
        );

        return (new MailMessage)
            ->subject("Welcome to PulseWA — {$this->tenant->name}")
            ->line("Your workspace \"{$this->tenant->name}\" has been provisioned.")
            ->line('Click the button below to set your password and sign in. This link expires in 48 hours.')
            ->action('Set Up Password', $setupUrl);
    }
}
