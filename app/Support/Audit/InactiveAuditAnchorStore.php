<?php

namespace App\Support\Audit;

use RuntimeException;

/**
 * Used when the independent anchor path is intentionally empty.
 *
 * Verification then reports anchor protection as inactive. A database-only
 * rewind of an uncheckpointed tail is not detected by this store.
 */
class InactiveAuditAnchorStore implements AuditAnchorStore
{
    public function status(): AuditAnchorStatus
    {
        return AuditAnchorStatus::inactive();
    }

    public function exclusive(callable $callback): mixed
    {
        return $callback($this);
    }

    public function put(array $anchor): void
    {
        throw new RuntimeException('Independent audit anchors are inactive until an off-database path is configured.');
    }
}
