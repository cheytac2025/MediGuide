<?php

namespace App\Support\Audit;

interface AuditAnchorStore
{
    public function status(): AuditAnchorStatus;

    /**
     * @template T
     *
     * @param  callable(self): T  $callback
     * @return T
     */
    public function exclusive(callable $callback): mixed;

    /**
     * @param  array{sequence: int, tag: string, key_version: int, occurred_at: string, previous_anchor_tag: string, anchor_tag: string}  $anchor
     */
    public function put(array $anchor): void;
}
