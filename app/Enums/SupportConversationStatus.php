<?php

namespace App\Enums;

enum SupportConversationStatus: string
{
    case Pending = 'pending';
    case AwaitingAdmin = 'awaiting_admin';
    case AiActive = 'ai_active';
    case HumanActive = 'human_active';
    case Escalated = 'escalated';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::AwaitingAdmin => 'Awaiting Admin',
            self::AiActive => 'AI Active',
            self::HumanActive => 'Human Active',
            self::Escalated => 'Escalated',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Resolved, self::Closed], true);
    }

    /**
     * @return list<self>
     */
    public static function inboxFilter(string $filter): array
    {
        return match ($filter) {
            'pending' => [self::Pending, self::AwaitingAdmin],
            'active' => [self::AiActive, self::HumanActive],
            'escalated' => [self::Escalated],
            'resolved' => [self::Resolved, self::Closed],
            default => [
                self::Pending,
                self::AwaitingAdmin,
                self::AiActive,
                self::HumanActive,
                self::Escalated,
                self::Resolved,
                self::Closed,
            ],
        };
    }
}
