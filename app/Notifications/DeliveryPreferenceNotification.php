<?php

namespace App\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DeliveryPreferenceNotification extends Notification implements ShouldQueue
{
    public function __construct(public string $trackingNumber, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Choose your FastCargo delivery slot')
            ->line('Shipment '.$this->trackingNumber.' has arrived at the destination hub.')
            ->action('Choose a delivery slot', $this->url);
    }

    public function text(): string
    {
        return 'Shipment '.$this->trackingNumber." has arrived. Choose a delivery slot:\n".$this->url;
    }
}
