<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

final class AdminHeader
{
    /**
     * @return array{name: string, first_name: string, role: string, initials: string, unread_support: int}
     */
    public static function from(User $user): array
    {
        return [
            'name' => $user->name,
            'first_name' => $user->first_name ?: Str::before($user->name, ' ') ?: $user->name,
            'role' => 'IT Administrator',
            'initials' => $user->initials(),
            'unread_support' => $user->unreadNotifications()
                ->where('data->event', 'support_admin_attention')
                ->count(),
        ];
    }
}
