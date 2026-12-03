<?php

namespace App\Support;

use App\Models\User;

// One place that answers "should this person only see their own work?"
class Access
{
    // Roles limited to records they created or that are assigned to them.
    public const OWN_ONLY_ROLES = ['sales_representative', 'field_officer'];

    public static function ownOnly(?User $user = null): bool
    {
        $user ??= auth()->user();

        if (! $user || $user->is_super_admin) {
            return false;
        }

        // an administrator who also holds a limited role is NOT limited
        if ($user->hasAnyRole(['company_admin', 'management', 'sales_manager', 'supervisor'])) {
            return false;
        }

        return $user->hasAnyRole(self::OWN_ONLY_ROLES);
    }
}
