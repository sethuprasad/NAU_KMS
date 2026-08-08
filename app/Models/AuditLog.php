<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;
use App\Helpers\Auth;

/**
 * Immutable audit trail writer, kept lightweight per Module 00 §2. Per
 * project architecture, PDO is the only database access layer, so this
 * single-table insert goes through App\Database\DB. Never allowed to
 * break the calling action — failures are logged server-side and swallowed.
 */
class AuditLog
{
    public static function record(
        string $action,
        string $module,
        ?string $recordId = null,
        ?array $oldValue = null,
        ?array $newValue = null,
        string $description = ''
    ): void {
        $user = Auth::user();

        try {
            DB::execute(
                'INSERT INTO audit_log
                    (id, user_id, user_email, action, module, record_id, old_value, new_value, description, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    DB::uuid(),
                    $user['id'] ?? null,
                    $user['email'] ?? null,
                    $action,
                    $module,
                    $recordId,
                    $oldValue !== null ? json_encode($oldValue) : null,
                    $newValue !== null ? json_encode($newValue) : null,
                    $description,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
                ]
            );
        } catch (\Throwable $e) {
            error_log('AuditLog::record failed: ' . $e->getMessage());
        }
    }

    private static function buildFilters(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['module'])) {
            $where[]  = 'module = ?';
            $params[] = $filters['module'];
        }
        if (!empty($filters['action'])) {
            $where[]  = 'action = ?';
            $params[] = $filters['action'];
        }
        if (!empty($filters['search'])) {
            $s       = '%' . $filters['search'] . '%';
            $where[] = '(user_email ILIKE ? OR description ILIKE ?)';
            $params  = array_merge($params, [$s, $s]);
        }
        if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_from'])) {
            $where[]  = 'created_at >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'])) {
            $where[]  = 'created_at <= ?::date + 1';
            $params[] = $filters['date_to'];
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;

        return DB::fetchAll(
            "SELECT * FROM audit_log WHERE {$whereSql} ORDER BY created_at DESC LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(array $filters = []): int
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $row = DB::fetchOne("SELECT COUNT(*) AS n FROM audit_log WHERE {$whereSql}", $params);
        return (int) ($row['n'] ?? 0);
    }
}
