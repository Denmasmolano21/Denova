<?php

declare(strict_types=1);

/**
 * DENOVA Email Module
 * Safe email sending helper defaulting to 'log' driver in development.
 * Strictly blocks CRLF header injection in recipients, subjects, and custom headers.
 */

if (!function_exists('DenovaEmailConfigStore')) {
    /**
     * @param array<string, mixed>|null $overrides
     * @return array<string, mixed>
     */
    function DenovaEmailConfigStore(?array $overrides = null, bool $reset = false): array
    {
        static $defaults = [
            'driver' => 'log', // 'log' or 'mail'
            'from_address' => 'no-reply@denova.local',
            'from_name' => 'DENOVA App',
            'log_file' => null,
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

if (!function_exists('EmailConfigure')) {
    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    function EmailConfigure(array $config): array
    {
        if (isset($config['driver'])) {
            $driver = strtolower((string) $config['driver']);
            if (!in_array($driver, ['log', 'mail'], true)) {
                throw new InvalidArgumentException("Unsupported email driver '{$driver}'. Supported: log, mail.");
            }
            $config['driver'] = $driver;
        }
        return DenovaEmailConfigStore($config);
    }
}

if (!function_exists('EmailAssertHeaderSafe')) {
    function EmailAssertHeaderSafe(string $value, string $field): string
    {
        if (preg_match('/[\r\n\0]/', $value) === 1) {
            throw new InvalidArgumentException("Unsafe control characters detected in email {$field}.");
        }
        return $value;
    }
}

if (!function_exists('SendEmail')) {
    /**
     * Send an email via the configured driver ('log' by default, or PHP 'mail').
     *
     * @param array<string, string> $headers
     * @return array{ok: bool, driver: string, error: ?string, message_id: string}
     */
    function SendEmail(string $to, string $subject, string $body, array $headers = [], bool $isHtml = false): array
    {
        $cfg = DenovaEmailConfigStore();
        $to = EmailAssertHeaderSafe(trim($to), 'recipient');
        $subject = EmailAssertHeaderSafe(trim($subject), 'subject');
        $fromAddress = EmailAssertHeaderSafe(trim((string) $cfg['from_address']), 'from_address');
        $fromName = EmailAssertHeaderSafe(trim((string) $cfg['from_name']), 'from_name');

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("Invalid recipient email address: '{$to}'.");
        }
        if (filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("Invalid sender email address: '{$fromAddress}'.");
        }
        if ($subject === '') {
            throw new InvalidArgumentException('Email subject cannot be empty.');
        }

        $messageId = '<' . bin2hex(random_bytes(12)) . '@denova.local>';
        $contentType = $isHtml ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8';

        $compiledHeaders = [
            'From' => $fromName !== '' ? "{$fromName} <{$fromAddress}>" : $fromAddress,
            'MIME-Version' => '1.0',
            'Content-Type' => $contentType,
            'Message-ID' => $messageId,
        ];

        foreach ($headers as $name => $value) {
            $safeName = EmailAssertHeaderSafe(trim((string) $name), "header '{$name}'");
            $safeValue = EmailAssertHeaderSafe(trim((string) $value), "header '{$name}' value");
            if ($safeName === '') {
                continue;
            }
            $compiledHeaders[$safeName] = $safeValue;
        }

        $driver = (string) $cfg['driver'];

        if ($driver === 'log') {
            $record = [
                'message_id' => $messageId,
                'to' => $to,
                'from' => $compiledHeaders['From'],
                'subject' => $subject,
                'is_html' => $isHtml,
                'body_preview' => substr($body, 0, 200),
            ];
            DenovaLog("Email queued (log driver) to {$to}: {$subject}", 'INFO', $record);

            $logFile = $cfg['log_file'];
            if (is_string($logFile) && $logFile !== '') {
                $dir = dirname($logFile);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $entry = json_encode(array_merge($record, [
                    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                    'headers' => $compiledHeaders,
                    'body' => $body,
                ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
                file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
            }

            return ['ok' => true, 'driver' => 'log', 'error' => null, 'message_id' => $messageId];
        }

        $headerLines = [];
        foreach ($compiledHeaders as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }
        $sent = mail($to, $subject, $body, implode("\r\n", $headerLines));

        if (!$sent) {
            DenovaLog("Email delivery failed (mail driver) to {$to}", 'ERROR', ['subject' => $subject]);
            return ['ok' => false, 'driver' => 'mail', 'error' => 'PHP mail() returned false.', 'message_id' => $messageId];
        }

        return ['ok' => true, 'driver' => 'mail', 'error' => null, 'message_id' => $messageId];
    }
}
