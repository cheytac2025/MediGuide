<?php

namespace App\Models;

use App\Casts\EncryptedPatientData;
use App\Enums\SupportMessageSenderType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $support_conversation_id
 * @property SupportMessageSenderType $sender_type
 * @property int|null $sender_user_id
 * @property string $body
 * @property string|null $client_message_id
 * @property bool $is_visible_to_patient
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SupportConversation $conversation
 * @property-read User|null $sender
 */
class SupportMessage extends Model
{
    protected $fillable = [
        'support_conversation_id',
        'sender_type',
        'sender_user_id',
        'body',
        'client_message_id',
        'is_visible_to_patient',
        'metadata',
    ];

    /**
     * @return BelongsTo<SupportConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'support_conversation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sender_type' => SupportMessageSenderType::class,
            'body' => EncryptedPatientData::class,
            'is_visible_to_patient' => 'boolean',
            'metadata' => 'array',
        ];
    }
}
