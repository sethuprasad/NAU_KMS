<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Access-permission line items on a request (the "ask" — Requirement 1
 * §1/§2). Separate from App\Models\AccessPermission (the "grant") so
 * modifying/extending/revoking a live permission never rewrites the
 * original request history.
 */
class RequestAccessItem
{
    public static function forRequest(string $requestId): array
    {
        return DB::fetchAll(
            "SELECT rai.*, apt.name AS permission_type_name, b.name AS building_name, r.room_number
             FROM request_access_items rai
             LEFT JOIN access_permission_types apt ON apt.id = rai.permission_type_id
             LEFT JOIN buildings b ON b.id = rai.building_id
             LEFT JOIN rooms r ON r.id = rai.room_id
             WHERE rai.request_id = ?
             ORDER BY rai.created_at",
            [$requestId]
        );
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM request_access_items WHERE id = ?', [$id]);
    }

    public static function updateStatus(string $id, string $status): void
    {
        DB::execute('UPDATE request_access_items SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
    }

    public static function update(string $id, array $data): void
    {
        DB::execute(
            'UPDATE request_access_items
             SET permission_type_id = ?, building_id = ?, room_id = ?, area_description = ?,
                 is_permanent = ?, start_date = ?, end_date = ?,
                 time_restriction_start = ?, time_restriction_end = ?, weekday_mask = ?, notes = ?, updated_at = NOW()
             WHERE id = ?',
            [
                $data['permission_type_id'] ?: null, $data['building_id'] ?: null, $data['room_id'] ?: null,
                $data['area_description'] ?? null, !empty($data['is_permanent']),
                $data['start_date'] ?: null, $data['end_date'] ?: null,
                $data['time_restriction_start'] ?: null, $data['time_restriction_end'] ?: null,
                $data['weekday_mask'] ?? null, $data['notes'] ?? null, $id,
            ]
        );
    }

    /** Administrator "Grant additional access areas" (Requirement 1 §2). */
    public static function addToRequest(string $requestId, array $data): string
    {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO request_access_items
                (id, request_id, permission_type_id, building_id, room_id, area_description,
                 is_permanent, start_date, end_date, time_restriction_start, time_restriction_end, weekday_mask, notes, added_by_admin)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE)',
            [
                $id, $requestId, $data['permission_type_id'] ?: null, $data['building_id'] ?: null, $data['room_id'] ?: null,
                $data['area_description'] ?? null, !empty($data['is_permanent']),
                $data['start_date'] ?: null, $data['end_date'] ?: null,
                $data['time_restriction_start'] ?: null, $data['time_restriction_end'] ?: null,
                $data['weekday_mask'] ?? null, $data['notes'] ?? null,
            ]
        );
        return $id;
    }

    /** Administrator "Remove requested access areas" (Requirement 1 §2). */
    public static function remove(string $id): void
    {
        self::updateStatus($id, 'rejected');
    }
}
