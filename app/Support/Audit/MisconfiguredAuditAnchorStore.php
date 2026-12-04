<?php

namespace App\Support\Audit;

use RuntimeException;

/**
 * A non-empty anchor path that is not an absolute location outside the web root.
 */
class MisconfiguredAuditAnchorStore implements AuditAnchorStore
{
    public const MESSAGE = 'Independent anchor protection is misconfigured. The path must be an absolute location outside the web root.';

    public function status(): AuditAnchorStatus
    {
        return AuditAnchorStatus::problem('misconfigured', self::MESSAGE);
    }

    public function exclusive(callable $callback): mixed
    {
        throw new RuntimeException(self::MESSAGE);
    }

    public function put(array $anchor): void
    {
        throw new RuntimeException(self::MESSAGE);
    }
}
