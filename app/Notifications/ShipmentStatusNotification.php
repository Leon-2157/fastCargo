<?php

namespace App\Notifications;

use App\Modules\Shared\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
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
        $channels = [];

        if (! ($notifiable instanceof User) || $notifiable->notificationChannelEnabled('in_app')) {
            $channels[] = 'database';
            $channels[] = 'broadcast';
        }

        if ($notifiable instanceof User && $notifiable->notificationChannelEnabled('email') && static::class === self::class) {
            $email = strtolower(trim((string) ($notifiable->email ?? '')));
            $isBlockedDemoDomain = ! app()->environment('testing')
                && (str_ends_with($email, '@example.com') || str_ends_with($email, '@example.org'));

            if ($email !== '' && ! $isBlockedDemoDomain) {
                $channels[] = 'mail';
            }
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->trackingNumber !== ''
            ? "[FastCargo] {$this->title} ({$this->trackingNumber})"
            : "[FastCargo] {$this->title}";

        $mail = (new MailMessage)
            ->subject($subject)
            ->line($this->message);

        if ($this->actionUrl) {
            $mail->action(__('View Details'), $this->resolvePortalActionUrl($notifiable, $this->actionUrl));
        }

        return $mail;
    }

    private function resolvePortalActionUrl(object $notifiable, string $actionUrl): string
    {
        if (str_starts_with($actionUrl, 'http://') || str_starts_with($actionUrl, 'https://')) {
            return $actionUrl;
        }

        $base = match (true) {
            $notifiable instanceof User && $notifiable->isAdmin() => config('app.portal_urls.admin'),
            $notifiable instanceof User && $notifiable->isOperator() => config('app.portal_urls.operator'),
            default => config('app.portal_urls.customer'),
        };

        $resolvedBase = rtrim((string) ($base ?: config('app.url')), '/');

        return $resolvedBase.'/'.ltrim($actionUrl, '/');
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
