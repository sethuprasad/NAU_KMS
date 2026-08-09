<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Append-only workflow step log. This is the WORKFLOW-SPECIFIC narrative
 * shown on a request's internal detail timeline — who approved/rejected/
 * modified/overrode a request, and why. It complements, rather than
 * replaces, the existing generic App\Models\AuditLog: every method here is
 * expected to be called alongside an AuditLog::record('...', 'requests', ...)
 * so the existing System-wide Audit Trail page keeps working unmodified.
 */
class RequestApproval
{
    public static function forRequest(string $requestId): array
    {
        return DB::fetchAll(
            'SELECT ra.*, au.display_name AS actor_display_name
             FROM request_approvals ra
             LEFT JOIN app_users au ON au.id = ra.actor_user_id
             WHERE ra.request_id = ?
             ORDER BY ra.created_at',
            [$requestId]
        );
    }

    public static function record(
        string $requestId,
        string $step,
        string $action,
        string $actorEmail,
        ?string $actorUserId = null,
        ?string $actorRole = null,
        ?string $comments = null
    ): string {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO request_approvals (id, request_id, step, actor_user_id, actor_email, actor_role, action, comments)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $requestId, $step, $actorUserId, $actorEmail, $actorRole, $action, $comments]
        );
        return $id;
    }
}
