<?php

namespace App\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class CustomsHoldNotification extends ShipmentStatusNotification implements ShouldQueue
{
    public function __construct(string $trackingNumber, string $message, string $url)
    {
        parent::__construct($trackingNumber, 'CUSTOMS_HOLD', 'Customs documents need attention', $message, $url);
    }

    public function via(object $notifiable): array
    {
        return [
            ...parent::via($notifiable),
            ...($notifiable->notificationChannelEnabled('email') ? ['mail'] : []),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title)->line($this->message)->action('Open customs documents', $this->actionUrl);
    }
}
