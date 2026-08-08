<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Room model. Per Module 00 §3, "room owner" is now a descriptive contact
 * field (room_owner_name / room_owner_contact) — not a workflow actor, so
 * there is no more RoomOwner model / approval routing here.
 *
 * Per project architecture, PDO is the only database access layer for CRUD,
 * joins, and aggregation.
 */
class Room
{
    private static function buildFilters(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        $where[] = $filters['include_archived'] ?? false ? '1=1' : 'r.is_archived = false';

        if (!empty($filters['search'])) {
            $where[]  = '(r.room_number ILIKE ? OR r.room_description ILIKE ? OR b.name ILIKE ?)';
            $s = '%' . $filters['search'] . '%';
            array_push($params, $s, $s, $s);
        }
        if (!empty($filters['building_id'])) {
            $where[]  = 'r.building_id = ?';
            $params[] = $filters['building_id'];
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;

        return DB::fetchAll(
            "SELECT r.*, b.name AS building_name, b.code AS building_code,
                    COUNT(k.id) FILTER (WHERE k.is_archived = false) AS key_count
             FROM rooms r
             LEFT JOIN buildings b ON b.id = r.building_id
             LEFT JOIN keys k ON k.room_id = r.id
             WHERE {$whereSql}
             GROUP BY r.id, b.name, b.code
             ORDER BY b.name, r.room_number
             LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(array $filters = []): int
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $row = DB::fetchOne(
            "SELECT COUNT(*) AS n FROM rooms r LEFT JOIN buildings b ON b.id = r.building_id WHERE {$whereSql}",
            $params
        );
        return (int) ($row['n'] ?? 0);
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne(
            "SELECT r.*, b.name AS building_name, b.code AS building_code
             FROM rooms r LEFT JOIN buildings b ON b.id = r.building_id
             WHERE r.id = ?",
            [$id]
        );
    }

    /** Used by import to check for an existing (building, room_number) pair before inserting. */
    public static function findByBuildingAndNumber(string $buildingId, string $roomNumber): ?array
    {
        return DB::fetchOne('SELECT id FROM rooms WHERE building_id = ? AND room_number = ?', [$buildingId, $roomNumber]);
    }

    /** Keys currently associated with a room. */
    public static function keysForRoom(string $roomId): array
    {
        return DB::fetchAll(
            'SELECT k.id, k.key_number, k.status, kt.name AS key_type_name
             FROM keys k
             LEFT JOIN key_types kt ON kt.id = k.key_type_id
             WHERE k.room_id = ? AND k.is_archived = false
             ORDER BY k.key_number',
            [$roomId]
        );
    }

    public static function create(array $data): string
    {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO rooms (id, building_id, floor, room_number, room_description, department, room_owner_name, room_owner_contact, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['building_id'],
                $data['floor'] ?? null,
                $data['room_number'],
                $data['room_description'] ?? null,
                $data['department'] ?? null,
                $data['room_owner_name'] ?? null,
                $data['room_owner_contact'] ?? null,
                $data['notes'] ?? null,
            ]
        );
        return $id;
    }

    public static function update(string $id, array $data): bool
    {
        return DB::execute(
            'UPDATE rooms
             SET building_id = ?, floor = ?, room_number = ?, room_description = ?, department = ?,
                 room_owner_name = ?, room_owner_contact = ?, notes = ?, updated_at = NOW()
             WHERE id = ? AND is_archived = false',
            [
                $data['building_id'],
                $data['floor'] ?? null,
                $data['room_number'],
                $data['room_description'] ?? null,
                $data['department'] ?? null,
                $data['room_owner_name'] ?? null,
                $data['room_owner_contact'] ?? null,
                $data['notes'] ?? null,
                $id,
            ]
        ) > 0;
    }

    /** Soft-delete — Module 00 §4 Archive/Restore pattern, uniform across rooms/keys/holders. */
    public static function archive(string $id): bool
    {
        return DB::execute(
            'UPDATE rooms SET is_archived = true, archived_at = NOW(), updated_at = NOW() WHERE id = ? AND is_archived = false',
            [$id]
        ) > 0;
    }

    /**
     * Most-borrowed rooms (by total assignment count, all time) — feeds
     * the Monthly Summary email (Module 05 §2/§9).
     */
    public static function mostBorrowed(int $limit = 5): array
    {
        return DB::fetchAll(
            "SELECT r.room_number, b.name AS building_name, COUNT(ka.id) AS assignment_count
             FROM key_assignments ka
             JOIN keys k ON k.id = ka.key_id
             JOIN rooms r ON r.id = k.room_id
             LEFT JOIN buildings b ON b.id = r.building_id
             GROUP BY r.id, r.room_number, b.name
             ORDER BY assignment_count DESC
             LIMIT ?",
            [$limit]
        );
    }

    public static function restore(string $id): bool
    {
        return DB::execute(
            'UPDATE rooms SET is_archived = false, archived_at = NULL, updated_at = NOW() WHERE id = ? AND is_archived = true',
            [$id]
        ) > 0;
    }

    public static function validate(array $data, ?string $currentId = null): array
    {
        $errors = [];
        if (empty($data['room_number'])) {
            $errors[] = 'Room number is required';
        }
        if (empty($data['building_id'])) {
            $errors[] = 'Building is required';
        }
        if (empty($errors)) {
            $existing = DB::fetchOne(
                'SELECT id FROM rooms WHERE building_id = ? AND room_number = ?',
                [$data['building_id'], $data['room_number']]
            );
            if ($existing && $existing['id'] !== $currentId) {
                $errors[] = 'A room with this number already exists in this building';
            }
        }
        return $errors;
    }
}
