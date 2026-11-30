<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminSupportAvailabilityStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SupportChat\SupportAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportAvailabilityController extends Controller
{
    public function __construct(private SupportAvailabilityService $availability) {}

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'status' => ['required', Rule::enum(AdminSupportAvailabilityStatus::class)],
        ]);

        $status = AdminSupportAvailabilityStatus::from($validated['status']);
        $record = $this->availability->setStatus($user, $status);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $record->status->value,
                'effectively_available' => $this->availability->isEffectivelyAvailable($record),
                'last_heartbeat_at' => optional($record->last_heartbeat_at)?->toIso8601String(),
            ]);
        }

        return redirect()
            ->back()
            ->with('status', 'Support availability updated to '.$record->status->label().'.');
    }

    public function heartbeat(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->availability->heartbeat($user);

        return response()->json([
            'status' => $record->status->value,
            'effectively_available' => $this->availability->isEffectivelyAvailable($record),
            'last_heartbeat_at' => optional($record->last_heartbeat_at)?->toIso8601String(),
        ]);
    }
}
