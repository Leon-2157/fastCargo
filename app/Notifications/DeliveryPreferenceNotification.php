<?php

namespace App\Notifications;

use App\Modules\Shared\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DeliveryPreferenceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 15;

    public function __construct(public string $trackingNumber, public string $url)
    {
        $this->onQueue('notifications');
    }

    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User && ! $notifiable->notificationChannelEnabled('email')) {
            return [];
        }

        $email = strtolower((string) ($notifiable->routes['mail'] ?? ($notifiable->email ?? '')));
        if (! app()->environment('testing') && (str_ends_with($email, '@example.com') || str_ends_with($email, '@example.org'))) {
            return [];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('Choose your FastCargo delivery slot'))
            ->line(__('Shipment :tracking has arrived at the destination hub.', ['tracking' => $this->trackingNumber]))
            ->action(__('Choose a delivery slot'), $this->url);
    }

    public function text(): string
    {
        return __('Shipment :tracking has arrived. Choose a delivery slot:', ['tracking' => $this->trackingNumber])."\n".$this->url;
    }
}
