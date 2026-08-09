<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Lookup table for the kinds of access an Access Card request line item
 * can ask for (Requirement 1 §1: Building, Lab, Office, Storage Room,
 * Restricted Area, Equipment Room). Modeled after the existing KeyType
 * lookup for consistency.
 */
class AccessPermissionType
{
    public static function all(bool $activeOnly = true): array
    {
        $where = $activeOnly ? 'WHERE is_active = true' : '';
        return DB::fetchAll("SELECT * FROM access_permission_types {$where} ORDER BY sort_order, name");
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM access_permission_types WHERE id = ?', [$id]);
    }

    public static function create(string $name, ?string $description = null, int $sortOrder = 0): string
    {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO access_permission_types (id, name, description, sort_order) VALUES (?, ?, ?, ?)',
            [$id, $name, $description, $sortOrder]
        );
        return $id;
    }

    public static function setActive(string $id, bool $active): void
    {
        DB::execute('UPDATE access_permission_types SET is_active = ? WHERE id = ?', [$active, $id]);
    }
}
