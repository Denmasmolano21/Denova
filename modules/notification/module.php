<?php

declare(strict_types=1);

/**
 * DENOVA Notification Module
 * Lightweight multi-channel notifications (in_app, log, and optional email via `email` module).
 */

if (!function_exists('DenovaNotificationStore')) {
    /**
     * @return array<int, array{id: string, recipient: string, title: string, message: string, type: string, channel: string, read: bool, created_at: string, data: array<string, mixed>}>
     */
    function &DenovaNotificationStore(bool $clear = false): array
    {
        static $items = [];
        if ($clear) {
            $items = [];
        }
        return $items;
    }
}

if (!function_exists('DenovaNotificationConfigStore')) {
    /**
     * @param array<string, mixed>|null $overrides
     * @return array<string, mixed>
     */
    function DenovaNotificationConfigStore(?array $overrides = null, bool $reset = false): array
    {
        static $defaults = [
            'default_channels' => ['in_app'],
        ];

        static $config = null;

        if ($config === null || $reset) {
            $config = $defaults;
        }

        if ($overrides !== null) {
            $config = array_replace($config, $overrides);
        }

        return $config;
    }
}

if (!function_exists('NotificationConfigure')) {
    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    function NotificationConfigure(array $config): array
    {
        return DenovaNotificationConfigStore($config);
    }
}

if (!function_exists('Notify')) {
    /**
     * Send a notification to a recipient through one or more channels.
     * Supported channels: 'in_app', 'log', 'email' (requires `email` module).
     *
     * @param array<int, string>|null $channels
     * @param array<string, mixed>    $data
     * @return array{id: string, recipient: string, title: string, message: string, type: string, channels: array<int, string>, delivered: array<string, bool>}
     */
    function Notify(
        string $recipient,
        string $title,
        string $message,
        string $type = 'info',
        ?array $channels = null,
        array $data = []
    ): array {
        $recipient = trim($recipient);
        if ($recipient === '') {
            throw new InvalidArgumentException('Notification recipient cannot be empty.');
        }

        $allowedTypes = ['info', 'success', 'warning', 'error'];
        $type = strtolower(trim($type));
        if (!in_array($type, $allowedTypes, true)) {
            throw new InvalidArgumentException(
                "Invalid notification type '{$type}'. Allowed: " . implode(', ', $allowedTypes)
            );
        }

        $cfg = DenovaNotificationConfigStore();
        $targetChannels = $channels ?? (array) $cfg['default_channels'];
        $allowedChannels = ['in_app', 'log', 'email'];
        $id = 'ntf_' . bin2hex(random_bytes(8));
        $createdAt = gmdate('Y-m-d\TH:i:s\Z');
        $delivered = [];

        foreach ($targetChannels as $channel) {
            $ch = strtolower(trim((string) $channel));
            if (!in_array($ch, $allowedChannels, true)) {
                throw new InvalidArgumentException(
                    "Unsupported notification channel '{$ch}'. Allowed: " . implode(', ', $allowedChannels)
                );
            }

            if ($ch === 'in_app') {
                $store = &DenovaNotificationStore();
                $store[] = [
                    'id' => $id,
                    'recipient' => $recipient,
                    'title' => $title,
                    'message' => $message,
                    'type' => $type,
                    'channel' => 'in_app',
                    'read' => false,
                    'created_at' => $createdAt,
                    'data' => $data,
                ];
                $delivered['in_app'] = true;
            } elseif ($ch === 'log') {
                DenovaLog("Notification [{$type}] to {$recipient}: {$title}", 'INFO', [
                    'id' => $id,
                    'recipient' => $recipient,
                    'message' => $message,
                    'data' => $data,
                ]);
                $delivered['log'] = true;
            } elseif ($ch === 'email') {
                if (!function_exists('SendEmail')) {
                    throw new RuntimeException("Notification channel 'email' requires the 'email' module. Call UseModule('email').");
                }
                $emailResult = SendEmail($recipient, $title, $message);
                $delivered['email'] = (bool) ($emailResult['ok'] ?? false);
            }
        }

        return [
            'id' => $id,
            'recipient' => $recipient,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'channels' => array_values($targetChannels),
            'delivered' => $delivered,
        ];
    }
}

if (!function_exists('GetNotifications')) {
    /**
     * Retrieve in-app notifications, optionally filtered by recipient and unread status.
     *
     * @return array<int, array{id: string, recipient: string, title: string, message: string, type: string, channel: string, read: bool, created_at: string, data: array<string, mixed>}>
     */
    function GetNotifications(?string $recipient = null, bool $unreadOnly = false): array
    {
        $store = &DenovaNotificationStore();
        $result = [];

        foreach ($store as $item) {
            if ($recipient !== null && $item['recipient'] !== $recipient) {
                continue;
            }
            if ($unreadOnly && $item['read']) {
                continue;
            }
            $result[] = $item;
        }

        return $result;
    }
}

if (!function_exists('MarkNotificationRead')) {
    function MarkNotificationRead(string $notificationId): bool
    {
        $store = &DenovaNotificationStore();
        foreach ($store as &$item) {
            if ($item['id'] === $notificationId) {
                $item['read'] = true;
                return true;
            }
        }
        unset($item);
        return false;
    }
}

if (!function_exists('NotificationCount')) {
    function NotificationCount(?string $recipient = null, bool $unreadOnly = true): int
    {
        return count(GetNotifications($recipient, $unreadOnly));
    }
}

if (!function_exists('ClearNotifications')) {
    function ClearNotifications(?string $recipient = null): int
    {
        $store = &DenovaNotificationStore();
        if ($recipient === null) {
            $count = count($store);
            DenovaNotificationStore(true);
            return $count;
        }

        $remaining = [];
        $removed = 0;
        foreach ($store as $item) {
            if ($item['recipient'] === $recipient) {
                $removed++;
                continue;
            }
            $remaining[] = $item;
        }
        $store = $remaining;
        return $removed;
    }
}
