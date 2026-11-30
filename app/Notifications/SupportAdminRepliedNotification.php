<?php

namespace App\Notifications;

use App\Models\SupportConversation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SupportAdminRepliedNotification extends Notification
{
    use Queueable;

    public function __construct(public SupportConversation $conversation) {}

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
        return [
            'title' => 'Support Chat Reply',
            'message' => 'An administrator replied to your support conversation: '.($this->conversation->subject ?? 'Support request'),
            'support_conversation_id' => $this->conversation->id,
            'event' => 'support_admin_replied',
        ];
    }
}
