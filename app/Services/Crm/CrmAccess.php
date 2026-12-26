<?php

namespace App\Services\Crm;

use App\Enums\TeamPermission;
use App\Models\CrmObject;
use App\Models\CrmObjectPermission;
use App\Models\Team;
use App\Models\User;

class CrmAccess
{
    public static function can(
        User $user,
        Team $team,
        string $action,
        ?CrmObject $object = null,
    ): bool {
        $role = $user->teamRole($team)?->value;
        if ($role === null) {
            return false;
        }

        if ($object !== null) {
            $objectPermission = CrmObjectPermission::query()
                ->where('team_id', $team->id)
                ->where('crm_object_id', $object->id)
                ->where('role', $role)
                ->first();

            if ($objectPermission !== null) {
                return (bool) match ($action) {
                    'view' => $objectPermission->can_view,
                    'records' => $objectPermission->can_records,
                    'configure' => $objectPermission->can_configure,
                    'export' => $objectPermission->can_export,
                    default => false,
                };
            }
        }

        $override = $team->allowsCrmPermission($role, $action);
        if ($override !== null) {
            return $override;
        }

        return match ($action) {
            'view' => $user->hasTeamPermission($team, TeamPermission::ViewCrm),
            'records' => $user->hasTeamPermission($team, TeamPermission::ManageCrmRecords),
            'configure', 'export' => $user->hasTeamPermission($team, TeamPermission::ConfigureCrm),
            default => false,
        };
    }
}
