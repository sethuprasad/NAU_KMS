<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * The GRANTED access record (Requirement 1 §1/§2/§4/§5). Created when a
 * request_access_item is approved. Physical card inventory/issuance/
 * replacement/return is explicitly out of scope (owned by another
 * department, per the requirement doc) — this table tracks PERMISSION
 * only: who may access what, when, and under what restrictions.
 */
class AccessPermission
{
    private static function buildFilters(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[]  = 'ap.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['building_id'])) {
            $where[]  = 'ap.building_id = ?';
            $params[] = $filters['building_id'];
        }
        if (!empty($filters['room_id'])) {
            $where[]  = 'ap.room_id = ?';
            $params[] = $filters['room_id'];
        }
        if (!empty($filters['department'])) {
            $where[]  = 'ap.holder_department = ?';
            $params[] = $filters['department'];
        }
        if (!empty($filters['permission_type_id'])) {
            $where[]  = 'ap.permission_type_id = ?';
            $params[] = $filters['permission_type_id'];
        }
        if (isset($filters['is_permanent']) && $filters['is_permanent'] !== '') {
            $where[]  = 'ap.is_permanent = ?';
            $params[] = (bool) $filters['is_permanent'];
        }
        if (!empty($filters['search'])) {
            $s       = '%' . $filters['search'] . '%';
            $where[] = '(ap.holder_name ILIKE ? OR ap.holder_email ILIKE ? OR ap.holder_employee_id ILIKE ?)';
            $params  = array_merge($params, [$s, $s, $s]);
        }
        if (!empty($filters['expiring_within_days'])) {
            $where[]  = "ap.is_permanent = false AND ap.status = 'active' AND ap.end_date IS NOT NULL AND ap.end_date <= CURRENT_DATE + ?::int";
            $params[] = (int) $filters['expiring_within_days'];
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;
        return DB::fetchAll(
            "SELECT ap.*, b.name AS building_name, r.room_number, apt.name AS permission_type_name
             FROM access_permissions ap
             LEFT JOIN buildings b ON b.id = ap.building_id
             LEFT JOIN rooms r ON r.id = ap.room_id
             LEFT JOIN access_permission_types apt ON apt.id = ap.permission_type_id
             WHERE {$whereSql}
             ORDER BY ap.granted_at DESC LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(array $filters = []): int
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $row = DB::fetchOne("SELECT COUNT(*) AS n FROM access_permissions ap WHERE {$whereSql}", $params);
        return (int) ($row['n'] ?? 0);
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne(
            "SELECT ap.*, b.name AS building_name, r.room_number, apt.name AS permission_type_name
             FROM access_permissions ap
             LEFT JOIN buildings b ON b.id = ap.building_id
             LEFT JOIN rooms r ON r.id = ap.room_id
             LEFT JOIN access_permission_types apt ON apt.id = ap.permission_type_id
             WHERE ap.id = ?",
            [$id]
        );
    }

    /** Requirement 1 §5 "Temporary Access Expiring Soon". */
    public static function expiringSoon(int $days = 14): array
    {
        return DB::fetchAll(
            "SELECT ap.*, b.name AS building_name, r.room_number
             FROM access_permissions ap
             LEFT JOIN buildings b ON b.id = ap.building_id
             LEFT JOIN rooms r ON r.id = ap.room_id
             WHERE ap.status = 'active' AND ap.is_permanent = false
               AND ap.end_date IS NOT NULL AND ap.end_date BETWEEN CURRENT_DATE AND CURRENT_DATE + ?::int
             ORDER BY ap.end_date",
            [$days]
        );
    }

    /**
     * Grant a permission from an approved request_access_item (Requirement
     * 3 Step 6). Resolves/links a key_holders row where possible so Access
     * Card reports can filter by the same Employee/Department fields used
     * for keys (plan Recommendation §7.3), without requiring one to exist.
     */
    public static function grantFromRequestItem(string $requestAccessItemId, string $requestId, array $holder, string $grantedById): string
    {
        $item = RequestAccessItem::findById($requestAccessItemId);
        if (!$item || $item['status'] !== 'approved') {
            throw new \RuntimeException('This access item is not in an approved, grantable state');
        }

        $id = DB::uuid();
        DB::execute(
            'INSERT INTO access_permissions
                (id, request_access_item_id, request_id, key_holder_id, holder_name, holder_employee_id, holder_email, holder_department,
                 permission_type_id, building_id, room_id, area_description,
                 is_permanent, start_date, end_date, time_restriction_start, time_restriction_end, weekday_mask,
                 status, granted_by, granted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $id, $requestAccessItemId, $requestId,
                $holder['key_holder_id'] ?? null, $holder['name'], $holder['employee_id'], $holder['email'], $holder['department'] ?? null,
                $item['permission_type_id'], $item['building_id'], $item['room_id'], $item['area_description'],
                $item['is_permanent'], $item['start_date'] ?: date('Y-m-d'), $item['end_date'],
                $item['time_restriction_start'], $item['time_restriction_end'], $item['weekday_mask'],
                'active', $grantedById,
            ]
        );

        RequestAccessItem::updateStatus($requestAccessItemId, 'approved');

        return $id;
    }

    /** Extend temporary access (Requirement 1 §2 "Extend temporary access"). */
    public static function extend(string $id, string $newEndDate, string $actorId): void
    {
        $perm = self::findById($id);
        if (!$perm || $perm['status'] !== 'active') {
            throw new \RuntimeException('Only an active permission can be extended');
        }
        if (!empty($perm['end_date']) && $newEndDate <= $perm['end_date']) {
            throw new \InvalidArgumentException('The new end date must be after the current end date');
        }
        DB::execute('UPDATE access_permissions SET end_date = ?, is_permanent = false, updated_at = NOW() WHERE id = ?', [$newEndDate, $id]);
    }

    /** Shorten temporary access duration (Requirement 1 §2 "Shorten access duration"). */
    public static function shorten(string $id, string $newEndDate, string $actorId): void
    {
        $perm = self::findById($id);
        if (!$perm || $perm['status'] !== 'active') {
            throw new \RuntimeException('Only an active permission can be shortened');
        }
        if ($newEndDate < date('Y-m-d')) {
            throw new \InvalidArgumentException('The new end date cannot be in the past');
        }
        if (!empty($perm['end_date']) && $newEndDate >= $perm['end_date']) {
            throw new \InvalidArgumentException('The new end date must be before the current end date');
        }
        DB::execute('UPDATE access_permissions SET end_date = ?, is_permanent = false, updated_at = NOW() WHERE id = ?', [$newEndDate, $id]);
    }

    /** Revoke previously approved access (Requirement 1 §2 "Revoke previously approved access"). */
    public static function revoke(string $id, string $reason, string $actorId): void
    {
        $perm = self::findById($id);
        if (!$perm || $perm['status'] !== 'active') {
            throw new \RuntimeException('Only an active permission can be revoked');
        }
        DB::execute(
            "UPDATE access_permissions SET status = 'revoked', revoked_by = ?, revoked_at = NOW(), revoke_reason = ?, updated_at = NOW() WHERE id = ?",
            [$actorId, $reason, $id]
        );
    }

    /** Flip anything whose end_date has passed to 'expired' — called by the existing reminders cron pattern. */
    public static function flipExpired(): int
    {
        return DB::execute(
            "UPDATE access_permissions SET status = 'expired', updated_at = NOW()
             WHERE status = 'active' AND is_permanent = false AND end_date IS NOT NULL AND end_date < CURRENT_DATE"
        );
    }

    public static function stats(): array
    {
        $row = DB::fetchOne(
            "SELECT
                COUNT(*) FILTER (WHERE status = 'active')                                            AS active_total,
                COUNT(*) FILTER (WHERE status = 'active' AND is_permanent = false
                                  AND end_date IS NOT NULL AND end_date <= CURRENT_DATE + 14)         AS expiring_soon,
                COUNT(*) FILTER (WHERE status = 'revoked')                                            AS revoked_total,
                COUNT(*) FILTER (WHERE status = 'expired')                                            AS expired_total
             FROM access_permissions"
        );
        return $row ?: ['active_total' => 0, 'expiring_soon' => 0, 'revoked_total' => 0, 'expired_total' => 0];
    }
}
