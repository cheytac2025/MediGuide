<?php

namespace App\Models;

use App\Enums\AdminSupportAvailabilityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property AdminSupportAvailabilityStatus $status
 * @property Carbon|null $last_heartbeat_at
 * @property Carbon|null $status_changed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class AdministratorSupportAvailability extends Model
{
    protected $table = 'administrator_support_availability';

    protected $fillable = [
        'user_id',
        'status',
        'last_heartbeat_at',
        'status_changed_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AdminSupportAvailabilityStatus::class,
            'last_heartbeat_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }
}
