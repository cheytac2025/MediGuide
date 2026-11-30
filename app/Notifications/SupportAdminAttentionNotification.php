<?php

namespace App\Notifications;

use App\Models\SupportConversation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SupportAdminAttentionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public SupportConversation $conversation,
        public string $eventKey = 'support_attention',
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title: string, message: string, support_conversation_id: int, event: string}
     */
    public function toArray(object $notifiable): array
    {
        [$title, $message] = match ($this->eventKey) {
            'awaiting_acceptance' => [
                'New Support Concern',
                'A patient is waiting for an administrator to accept their support chat.',
            ],
            'human_requested' => [
                'Human Assistance Requested',
                'A patient requested human assistance in Support Chat.',
            ],
            'ai_escalated' => [
                'Support Escalation',
                'Claude AI escalated an unresolved patient support concern.',
            ],
            'ai_failed' => [
                'Support AI Unavailable',
                'AI could not complete a support reply. Follow-up is required.',
            ],
            'new_patient_message' => [
                'Support Chat Message',
                'A patient sent a new message in an active support conversation.',
            ],
            default => [
                'Support Inbox Update',
                'A patient support conversation needs attention.',
            ],
        };

        return [
            'title' => $title,
            'message' => $message.' Subject: '.($this->conversation->subject ?? 'Support request'),
            'support_conversation_id' => $this->conversation->id,
            'event' => 'support_admin_attention',
        ];
    }
}
