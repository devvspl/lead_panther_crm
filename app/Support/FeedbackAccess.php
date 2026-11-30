<?php

namespace App\Support;

use App\Models\User;

final class FeedbackAccess
{
    public static function review(?User $user): bool
    {
        return $user?->status === 'active' && $user->hasAnyRole(['Super Admin', 'super-admin']);
    }

    public static function submit(?User $user): bool
    {
        return $user?->status === 'active' && ! self::review($user)
            && in_array(NavigationConfig::getRoleKey($user), ['builder', 'team-leader', 'sales-executive', 'client', 'broker', 'channel-partner'], true);
    }
}
