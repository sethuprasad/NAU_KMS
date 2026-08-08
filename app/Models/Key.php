<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Key model. Module 00 §6 replaces the old qty_owned/qty_available/
 * qty_issued model with one row per physical key — status transitions
 * (available -> assigned -> available/lost/damaged/retired) plus an
 * explicit current_holder_id do the work qty tracking used to do.
 *
 * Per project architecture, PDO is the only database access layer for
 * CRUD, joins, and aggregate reporting.
 */
class Key
{
    private static function buildFilters(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        $where[] = ($filters['include_archived'] ?? false) ? '1=1' : 'k.is_archived = false';

        if (!empty($filters['status'])) {
            $where[]  = 'k.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['building_id'])) {
            $where[]  = 'k.building_id = ?';
            $params[] = $filters['building_id'];
        }
        if (!empty($filters['key_type_id'])) {
            $where[]  = 'k.key_type_id = ?';
            $params[] = $filters['key_type_id'];
        }
        if (!empty($filters['search'])) {
            $where[]  = '(k.key_number ILIKE ? OR k.barcode_value ILIKE ? OR r.room_number ILIKE ? OR b.name ILIKE ?)';
            $s = '%' . $filters['search'] . '%';
            array_push($params, $s, $s, $s, $s);
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;

        return DB::fetchAll(
            "SELECT k.*,
                    b.name AS building_name,
                    r.room_number, r.room_description,
                    kt.name AS key_type_name,
                    kh.name AS current_holder_name, kh.nau_id AS current_holder_nau_id
             FROM keys k
             LEFT JOIN buildings b   ON b.id  = k.building_id
             LEFT JOIN rooms r       ON r.id  = k.room_id
             LEFT JOIN key_types kt  ON kt.id = k.key_type_id
             LEFT JOIN key_holders kh ON kh.id = k.current_holder_id
             WHERE {$whereSql}
             ORDER BY k.key_number
             LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(array $filters = []): int
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $row = DB::fetchOne(
            "SELECT COUNT(*) AS n
             FROM keys k
             LEFT JOIN buildings b ON b.id = k.building_id
             LEFT JOIN rooms r     ON r.id = k.room_id
             WHERE {$whereSql}",
            $params
        );
        return (int) ($row['n'] ?? 0);
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne(
            "SELECT k.*,
                    b.name AS building_name,
                    r.room_number, r.room_description,
                    kt.name AS key_type_name,
                    kh.name AS current_holder_name, kh.nau_id AS current_holder_nau_id
             FROM keys k
             LEFT JOIN buildings b   ON b.id  = k.building_id
             LEFT JOIN rooms r       ON r.id  = k.room_id
             LEFT JOIN key_types kt  ON kt.id = k.key_type_id
             LEFT JOIN key_holders kh ON kh.id = k.current_holder_id
             WHERE k.id = ?",
            [$id]
        );
    }

    public static function findByKeyNumber(string $keyNumber): ?array
    {
        return DB::fetchOne('SELECT * FROM keys WHERE key_number = ?', [$keyNumber]);
    }

    // ── Aggregates ───────────────────────────────────────────────────

    public static function stats(): array
    {
        return DB::fetchOne(
            "SELECT
               COUNT(*) FILTER (WHERE is_archived = false)              AS grand_total,
               COUNT(*) FILTER (WHERE status = 'available' AND is_archived = false) AS total_available,
               COUNT(*) FILTER (WHERE status = 'assigned'  AND is_archived = false) AS total_assigned,
               COUNT(*) FILTER (WHERE status = 'lost')                  AS total_lost,
               COUNT(*) FILTER (WHERE status = 'damaged')               AS total_damaged,
               COUNT(*) FILTER (WHERE status = 'retired')               AS total_retired
             FROM keys"
        ) ?? [];
    }

    public static function byBuilding(?int $limit = null): array
    {
        $sql = "SELECT b.name AS building,
                       COUNT(k.id) FILTER (WHERE k.status = 'assigned')  AS assigned,
                       COUNT(k.id) FILTER (WHERE k.status = 'available') AS available
                FROM buildings b
                LEFT JOIN keys k ON k.building_id = b.id AND k.is_archived = false
                WHERE b.is_active = true
                GROUP BY b.name
                ORDER BY assigned DESC, b.name";
        if ($limit !== null) {
            $sql .= ' LIMIT ' . (int) $limit;
        }
        return DB::fetchAll($sql);
    }

    // ── Writes ───────────────────────────────────────────────────────

    public static function create(array $data): string
    {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO keys (id, key_number, barcode_value, description, building_id, room_id, key_type_id, status, storage_cabinet, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['key_number'],
                $data['barcode_value'] ?? null,
                $data['description'] ?? null,
                $data['building_id'] ?? null,
                $data['room_id'] ?? null,
                $data['key_type_id'] ?? null,
                'available',
                $data['storage_cabinet'] ?? null,
                $data['notes'] ?? null,
            ]
        );
        return $id;
    }

    public static function update(string $id, array $data): bool
    {
        return DB::execute(
            'UPDATE keys
             SET key_number = ?, barcode_value = ?, description = ?, building_id = ?, room_id = ?, key_type_id = ?,
                 storage_cabinet = ?, notes = ?, updated_at = NOW()
             WHERE id = ? AND is_archived = false',
            [
                $data['key_number'],
                $data['barcode_value'] ?? null,
                $data['description'] ?? null,
                $data['building_id'] ?? null,
                $data['room_id'] ?? null,
                $data['key_type_id'] ?? null,
                $data['storage_cabinet'] ?? null,
                $data['notes'] ?? null,
                $id,
            ]
        ) > 0;
    }

    public static function archive(string $id): bool
    {
        return DB::execute(
            "UPDATE keys SET is_archived = true, archived_at = NOW(), updated_at = NOW() WHERE id = ? AND is_archived = false",
            [$id]
        ) > 0;
    }

    public static function restore(string $id): bool
    {
        return DB::execute(
            'UPDATE keys SET is_archived = false, archived_at = NULL, updated_at = NOW() WHERE id = ? AND is_archived = true',
            [$id]
        ) > 0;
    }

    /** Status transitions — always called from within KeyAssignment's own transaction. */
    public static function setStatus(string $id, string $status, ?string $holderId): bool
    {
        return DB::execute(
            'UPDATE keys SET status = ?, current_holder_id = ?, updated_at = NOW() WHERE id = ?',
            [$status, $holderId, $id]
        ) > 0;
    }

    /**
     * Module 03 §2/§5/§6: manually return a lost/damaged key to the
     * available pool after it's recovered or repaired. Only valid from
     * status lost/damaged — a key that's currently assigned or already
     * available has no "restore" to do, and this must never be used to
     * bypass the issue flow (it never touches current_holder_id, which
     * stays NULL).
     */
    public static function restoreToAvailable(string $id): bool
    {
        return DB::execute(
            "UPDATE keys SET status = 'available', current_holder_id = NULL, updated_at = NOW()
             WHERE id = ? AND status IN ('lost','damaged')",
            [$id]
        ) > 0;
    }

    public static function validate(array $data, bool $isCreate = true, ?string $currentId = null): array
    {
        $errors = [];
        if (empty($data['key_number'])) {
            $errors[] = 'Key number is required';
        }
        if (empty($data['key_type_id'])) {
            $errors[] = 'Key type is required';
        }
        if (empty($errors) && !empty($data['key_number'])) {
            $existing = self::findByKeyNumber($data['key_number']);
            if ($existing && ($isCreate || $existing['id'] !== $currentId)) {
                $errors[] = 'Key number already exists';
            }
        }
        return $errors;
    }
}
