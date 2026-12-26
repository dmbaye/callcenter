<?php

namespace App\Services\Crm;

use App\Models\CrmAuditLog;

class CrmAudit
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function log(
        int $teamId,
        ?int $userId,
        string $action,
        string $entityType,
        ?int $entityId = null,
        array $meta = [],
    ): void {
        CrmAuditLog::query()->create([
            'team_id' => $teamId,
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'meta' => $meta ?: null,
        ]);
    }
}
