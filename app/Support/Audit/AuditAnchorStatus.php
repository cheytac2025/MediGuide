<?php

namespace App\Support\Audit;

/**
 * Result of reading the independent anchor file. Ready records are not yet authenticated.
 */
final class AuditAnchorStatus
{
    /**
     * @param  list<array{sequence: int, tag: string, key_version: int, occurred_at: string, previous_anchor_tag: string, anchor_tag: string}>  $records
     * @param  array{sequence: int, tag: string, key_version: int, occurred_at: string, previous_anchor_tag: string, anchor_tag: string}|null  $latest
     */
    private function __construct(
        public readonly string $state,
        public readonly array $records,
        public readonly ?array $latest,
        public readonly string $message,
    ) {}

    public static function inactive(): self
    {
        return new self('inactive', [], null, 'Independent anchor protection is inactive.');
    }

    /**
     * @param  list<array{sequence: int, tag: string, key_version: int, occurred_at: string, previous_anchor_tag: string, anchor_tag: string}>  $records
     */
    public static function ready(array $records): self
    {
        return new self('ready', $records, $records[array_key_last($records)], '');
    }

    public static function problem(string $state, string $message): self
    {
        return new self($state, [], null, $message);
    }
}
