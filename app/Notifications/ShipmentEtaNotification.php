<?php

namespace App\Notifications;

class ShipmentEtaNotification extends ShipmentStatusNotification
{
    public function via(object $notifiable): array
    {
        return $notifiable->notificationChannelEnabled('in_app') ? ['database'] : [];
    }
}
