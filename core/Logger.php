<?php

declare(strict_types=1);

namespace Denova\Core;

use InvalidArgumentException;

/**
 * Structured logger supporting in-memory capture, file output, and custom writers.
 */
class Logger
{
    private const LEVELS = ['DEBUG', 'INFO', 'WARNING', 'ERROR'];

    private ?string $logFile;

    /** @var (callable(string, array<string, mixed>): void)|null */
    private $writer;

    /** @var array<int, array{timestamp: string, level: string, message: string, context: array<string, mixed>}> */
    private array $records = [];

    /**
     * @param (callable(string, array<string, mixed>): void)|null $writer
     */
    public function __construct(?string $logFile = null, ?callable $writer = null)
    {
        $this->logFile = $logFile;
        $this->writer = $writer;
    }

    public function setLogFile(?string $logFile): void
    {
        $this->logFile = $logFile;
    }

    /**
     * @param callable(string, array<string, mixed>): void $writer
     */
    public function setWriter(?callable $writer): void
    {
        $this->writer = $writer;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $message, string $level = 'INFO', array $context = []): void
    {
        $level = strtoupper(trim($level));
        if (!in_array($level, self::LEVELS, true)) {
            throw new InvalidArgumentException(
                "Invalid log level '{$level}'. Allowed: " . implode(', ', self::LEVELS)
            );
        }

        $record = [
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];

        $this->records[] = $record;

        $contextSuffix = $context === []
            ? ''
            : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $line = "[{$record['timestamp']}] [{$level}] {$message}{$contextSuffix}" . PHP_EOL;

        if ($this->writer !== null) {
            ($this->writer)($line, $record);
        }

        if ($this->logFile !== null && $this->logFile !== '') {
            $dir = dirname($this->logFile);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * @return array<int, array{timestamp: string, level: string, message: string, context: array<string, mixed>}>
     */
    public function records(): array
    {
        return $this->records;
    }

    public function clear(): void
    {
        $this->records = [];
    }
}
