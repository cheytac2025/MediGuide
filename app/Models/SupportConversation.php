<?php

namespace App\Models;

use App\Enums\SupportConversationStatus;
use App\Enums\SupportHandledBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $patient_user_id
 * @property SupportConversationStatus $status
 * @property int|null $assigned_admin_user_id
 * @property SupportHandledBy $handled_by
 * @property string|null $subject
 * @property Carbon|null $last_message_at
 * @property Carbon|null $human_requested_at
 * @property Carbon|null $awaiting_admin_until
 * @property Carbon|null $accepted_at
 * @property Carbon|null $escalated_at
 * @property string|null $escalation_reason
 * @property Carbon|null $ai_failed_at
 * @property Carbon|null $resolved_at
 * @property int|null $resolved_by_user_id
 * @property Carbon|null $closed_at
 * @property Carbon|null $reopened_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $patient
 * @property-read User|null $assignedAdmin
 * @property-read User|null $resolvedBy
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SupportMessage> $messages
 */
class SupportConversation extends Model
{
    protected $fillable = [
        'patient_user_id',
        'status',
        'assigned_admin_user_id',
        'handled_by',
        'subject',
        'last_message_at',
        'human_requested_at',
        'awaiting_admin_until',
        'accepted_at',
        'escalated_at',
        'escalation_reason',
        'ai_failed_at',
        'resolved_at',
        'resolved_by_user_id',
        'closed_at',
        'reopened_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    /**
     * @return HasMany<SupportMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    public function belongsToPatient(User $user): bool
    {
        return (int) $this->patient_user_id === (int) $user->id;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SupportConversationStatus::class,
            'handled_by' => SupportHandledBy::class,
            'last_message_at' => 'datetime',
            'human_requested_at' => 'datetime',
            'awaiting_admin_until' => 'datetime',
            'accepted_at' => 'datetime',
            'escalated_at' => 'datetime',
            'ai_failed_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }
}
