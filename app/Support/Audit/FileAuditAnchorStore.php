<?php

namespace App\Support\Audit;

use RuntimeException;

/**
 * Append-only anchor file outside the database. Reading never creates it.
 * Every line is kept. A damaged line is not replaced by an older line.
 * The file does not make the database immutable. It lets verification notice
 * a chain that was rewound below the last anchored sequence.
 */
class FileAuditAnchorStore implements AuditAnchorStore
{
    public const MESSAGES = [
        'missing' => 'Independent anchor protection is configured, but the anchor file is missing.',
        'unreadable' => 'Independent anchor protection is configured, but the anchor file cannot be read.',
        'empty' => 'Independent anchor protection is configured, but the anchor file is empty.',
    ];

    public function __construct(private readonly string $path) {}

    public function status(): AuditAnchorStatus
    {
        if (! file_exists($this->path)) {
            return AuditAnchorStatus::problem('missing', self::MESSAGES['missing']);
        }

        if (! is_file($this->path) || ! is_readable($this->path)) {
            return AuditAnchorStatus::problem('unreadable', self::MESSAGES['unreadable']);
        }

        $raw = file_get_contents($this->path);

        if ($raw === false) {
            return AuditAnchorStatus::problem('unreadable', self::MESSAGES['unreadable']);
        }

        $body = rtrim($raw, "\r\n");

        if ($body === '') {
            return AuditAnchorStatus::problem('empty', self::MESSAGES['empty']);
        }

        $lines = preg_split("/\r\n|\n|\r/", $body);

        if ($lines === false || $lines === []) {
            return AuditAnchorStatus::problem('malformed', AuditAnchorRecord::MESSAGES['malformed']);
        }

        $records = [];

        foreach ($lines as $line) {
            $decoded = json_decode((string) $line, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return AuditAnchorStatus::problem('malformed', AuditAnchorRecord::MESSAGES['malformed']);
            }

            $inspected = AuditAnchorRecord::inspect($decoded);

            if ($inspected['anchor'] === null) {
                return AuditAnchorStatus::problem($inspected['state'], $inspected['message']);
            }

            $records[] = $inspected['anchor'];
        }

        return AuditAnchorStatus::ready($records);
    }

    public function exclusive(callable $callback): mixed
    {
        $directory = dirname($this->path);

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('The audit anchor directory could not be created.');
        }

        $lock = fopen($this->path.'.lock', 'c');

        if ($lock === false) {
            throw new RuntimeException('The audit anchor could not be locked.');
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('The audit anchor could not be locked.');
            }

            return $callback($this);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function put(array $anchor): void
    {
        $line = json_encode($anchor, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
        $handle = fopen($this->path, 'ab');

        if ($handle === false) {
            throw new RuntimeException('The audit anchor could not be written.');
        }

        try {
            if (! flock($handle, LOCK_EX) || fwrite($handle, $line) === false || ! fflush($handle)) {
                throw new RuntimeException('The audit anchor could not be written.');
            }

            if (function_exists('fsync')) {
                fsync($handle);
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
