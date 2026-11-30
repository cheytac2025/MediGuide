<?php

namespace App\Services\SupportChat;

use App\Enums\AdminSupportAvailabilityStatus;
use App\Enums\AuditAction;
use App\Enums\AuditOutcome;
use App\Enums\RoleName;
use App\Models\AdministratorSupportAvailability;
use App\Models\User;
use App\Support\Audit\AuditTrailService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SupportAvailabilityService
{
    public function forAdmin(User $admin): AdministratorSupportAvailability
    {
        return AdministratorSupportAvailability::query()->firstOrCreate(
            ['user_id' => $admin->id],
            [
                'status' => AdminSupportAvailabilityStatus::Offline,
                'status_changed_at' => now(),
            ],
        );
    }

    public function setStatus(User $admin, AdminSupportAvailabilityStatus $status, bool $heartbeat = true): AdministratorSupportAvailability
    {
        return DB::transaction(function () use ($admin, $status, $heartbeat): AdministratorSupportAvailability {
            $record = $this->forAdmin($admin);
            $previous = $record->status;
            $now = now();

            $record->status = $status;
            $record->status_changed_at = $now;

            if ($heartbeat || $status === AdminSupportAvailabilityStatus::Available) {
                $record->last_heartbeat_at = $now;
            }

            if ($status === AdminSupportAvailabilityStatus::Offline) {
                $record->last_heartbeat_at = $record->last_heartbeat_at ?? $now;
            }

            $record->save();

            if ($previous !== $status) {
                app(AuditTrailService::class)->recordFor(
                    AuditAction::SupportAvailabilityChanged,
                    AuditOutcome::Success,
                    $admin,
                    [
                        'from' => $previous->value,
                        'to' => $status->value,
                    ],
                    $admin,
                );
            }

            return $record->fresh() ?? $record;
        });
    }

    public function heartbeat(User $admin): AdministratorSupportAvailability
    {
        $record = $this->forAdmin($admin);
        $record->last_heartbeat_at = now();
        $record->save();

        return $record;
    }

    public function isEffectivelyAvailable(AdministratorSupportAvailability $record): bool
    {
        if ($record->status !== AdminSupportAvailabilityStatus::Available) {
            return false;
        }

        if (! $record->last_heartbeat_at instanceof Carbon) {
            return false;
        }

        $ttl = min(600, max(30, (int) config('support_chat.heartbeat_ttl_seconds', 120)));

        return $record->last_heartbeat_at->greaterThan(now()->subSeconds($ttl));
    }

    public function hasAvailableAdministrator(): bool
    {
        return $this->availableAdministrators()->isNotEmpty();
    }

    /**
     * @return Collection<int, User>
     */
    public function availableAdministrators(): Collection
    {
        $ttl = min(600, max(30, (int) config('support_chat.heartbeat_ttl_seconds', 120)));
        $cutoff = now()->subSeconds($ttl);

        return User::query()
            ->whereHas('role', fn ($query) => $query->where('slug', RoleName::ItAdministrator->value))
            ->whereHas('supportAvailability', function ($query) use ($cutoff): void {
                $query->where('status', AdminSupportAvailabilityStatus::Available->value)
                    ->where('last_heartbeat_at', '>=', $cutoff);
            })
            ->with('supportAvailability')
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function allAdministrators(): Collection
    {
        return User::query()
            ->whereHas('role', fn ($query) => $query->where('slug', RoleName::ItAdministrator->value))
            ->orderBy('name')
            ->get();
    }
}
