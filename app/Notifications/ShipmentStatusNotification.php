<?php

namespace App\Notifications;

use App\Modules\Shared\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class ShipmentStatusNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $trackingNumber,
        public string $status,
        public string $title,
        public string $message,
        public ?string $actionUrl = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User && ! $notifiable->notificationChannelEnabled('in_app')) {
            return [];
        }

        return ['database', 'broadcast'];
    }

    public function broadcastType(): string
    {
        return 'shipment.status.notification';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'tracking_number' => $this->trackingNumber,
            'status' => $this->status,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->actionUrl,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage([
            'id' => $this->id,
            'tracking_number' => $this->trackingNumber,
            'status' => $this->status,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->actionUrl,
            'created_at' => now()->toIso8601String(),
        ]);
    }
}
