<?php

return [
    'enabled' => (bool) env('NOTIFICATIONS_ENABLED', true),
    'reminders_enabled' => (bool) env('NOTIFICATIONS_REMINDERS_ENABLED', false),
    'prune_read_days' => (int) env('NOTIFICATIONS_PRUNE_READ_DAYS', 90),
    'prune_unread_days' => (int) env('NOTIFICATIONS_PRUNE_UNREAD_DAYS', 180),
];
