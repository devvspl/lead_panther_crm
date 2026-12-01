<?php

namespace App\Support;

use App\Models\{Lead, User};

class LeadQualityAccess
{
    public static function submit(?User $user): bool
    {
        return $user && $user->status === 'active' && $user->organization_id
            && in_array(NavigationConfig::getRoleKey($user), ['builder', 'team-leader', 'sales-executive'], true);
    }

    public static function lead(int $id, User $user): Lead
    {
        abort_unless(self::submit($user), 403);
        $lead = Lead::panelQuery($user)->find($id);
        abort_unless($lead, 404);
        return $lead;
    }
}
