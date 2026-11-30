<?php

namespace App\Services\SupportChat;

use App\Enums\AuditAction;
use App\Enums\AuditOutcome;
use App\Enums\SupportConversationStatus;
use App\Models\SupportConversation;
use App\Support\Audit\AuditTrailService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Retention for closed support conversations.
 *
 * Open conversations are never eligible. Deletion is refused unless the
 * retention policy flag is explicitly enabled.
 */
class SupportRetentionService
{
    public function __construct(private AuditTrailService $audit) {}

    public function isEnabled(): bool
    {
        return (bool) config('support_chat.retention_enabled', false);
    }

    public function retentionDays(): int
    {
        return min(3650, max(30, (int) config('support_chat.retention_days', 365)));
    }

    /**
     * @return Builder<SupportConversation>
     */
    public function eligible(): Builder
    {
        $cutoff = now()->subDays($this->retentionDays());

        return SupportConversation::query()
            ->whereIn('status', [
                SupportConversationStatus::Closed->value,
                SupportConversationStatus::Resolved->value,
            ])
            ->where(function (Builder $query) use ($cutoff): void {
                $query->where(function (Builder $closed) use ($cutoff): void {
                    $closed->whereNotNull('closed_at')
                        ->where('closed_at', '<=', $cutoff);
                })->orWhere(function (Builder $resolved) use ($cutoff): void {
                    $resolved->whereNull('closed_at')
                        ->whereNotNull('resolved_at')
                        ->where('resolved_at', '<=', $cutoff);
                });
            });
    }

    public function eligibleCount(): int
    {
        return $this->eligible()->count();
    }

    /**
     * Delete eligible conversations. Messages cascade.
     *
     * @return int Number of conversations removed
     */
    public function purge(): int
    {
        if (! $this->isEnabled()) {
            return 0;
        }

        $removed = 0;

        $this->eligible()->orderBy('id')->chunkById(50, function ($conversations) use (&$removed): void {
            foreach ($conversations as $conversation) {
                $conversation->delete();
                $removed++;
            }
        });

        if ($removed > 0) {
            $this->audit->record(
                AuditAction::SupportRetentionPurged,
                AuditOutcome::Success,
                'support_conversation',
                null,
                [
                    'removed' => $removed,
                    'retention_days' => $this->retentionDays(),
                ],
            );
        }

        return $removed;
    }
}
