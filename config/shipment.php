<?php

return [
    'delay_low_hours' => (int) env('SHIPMENT_DELAY_LOW_HOURS', 6),
    'delay_medium_hours' => (int) env('SHIPMENT_DELAY_MEDIUM_HOURS', 24),
    'delay_notification_hours' => (int) env('SHIPMENT_DELAY_NOTIFICATION_HOURS', 0),
];
