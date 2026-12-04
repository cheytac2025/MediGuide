<?php

namespace App\Support\Audit;

/**
 * Accepts one independent anchor record without coercing its fields.
 */
final class AuditAnchorRecord
{
    public const MESSAGES = [
        'malformed' => 'Independent anchor protection is configured, but an anchor record is malformed.',
        'incomplete' => 'Independent anchor protection is configured, but an anchor record is incomplete.',
        'invalid' => 'Independent anchor protection is configured, but an anchor record has an invalid field.',
    ];

    /**
     * @return array{state: string, anchor: array{sequence: int, tag: string, key_version: int, occurred_at: string, previous_anchor_tag: string, anchor_tag: string}|null, message: string}
     */
    public static function inspect(mixed $record): array
    {
        if (! is_array($record) || array_is_list($record)) {
            return self::problem('malformed');
        }

        foreach (['sequence', 'tag', 'key_version', 'occurred_at', 'previous_anchor_tag', 'anchor_tag'] as $key) {
            if (! array_key_exists($key, $record)) {
                return self::problem('incomplete');
            }
        }

        $sequence = $record['sequence'];
        $tag = $record['tag'];
        $keyVersion = $record['key_version'];
        $occurredAt = $record['occurred_at'];
        $previous = $record['previous_anchor_tag'];
        $signature = $record['anchor_tag'];
        $valid = is_int($sequence) && $sequence >= 1
            && is_string($tag) && preg_match('/^[0-9a-f]{64}$/', $tag) === 1
            && is_int($keyVersion) && $keyVersion >= 1
            && is_string($occurredAt) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $occurredAt) === 1
            && is_string($previous) && preg_match('/^[0-9a-f]{64}$/', $previous) === 1
            && is_string($signature) && preg_match('/^[0-9a-f]{64}$/', $signature) === 1;

        if (! $valid) {
            return self::problem('invalid');
        }

        return [
            'state' => 'ready',
            'anchor' => [
                'sequence' => $sequence,
                'tag' => $tag,
                'key_version' => $keyVersion,
                'occurred_at' => $occurredAt,
                'previous_anchor_tag' => $previous,
                'anchor_tag' => $signature,
            ],
            'message' => '',
        ];
    }

    /**
     * @return array{state: string, anchor: null, message: string}
     */
    private static function problem(string $state): array
    {
        return [
            'state' => $state,
            'anchor' => null,
            'message' => self::MESSAGES[$state],
        ];
    }
}
