<?php

namespace App\Notifications;

use App\Models\SupportConversation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SupportConversationResolvedNotification extends Notification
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
            'title' => 'Support Concern Resolved',
            'message' => 'Your support conversation was marked resolved. You can reopen it if you still need help.',
            'support_conversation_id' => $this->conversation->id,
            'event' => 'support_conversation_resolved',
        ];
    }
}
