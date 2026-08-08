<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * key_types lookup table (Standard, Master, Sub-Master, Spare, Duplicate).
 *
 * Module 02 §6: same deactivate-instead-of-delete pattern as Building.
 */
class KeyType
{
    public static function all(): array
    {
        return DB::fetchAll('SELECT * FROM key_types ORDER BY name');
    }

    /** Active-only list — used by Add/Edit Key dropdowns. */
    public static function activeList(): array
    {
        return DB::fetchAll('SELECT * FROM key_types WHERE is_active = true ORDER BY name');
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM key_types WHERE id = ?', [$id]);
    }

    public static function create(array $data): string
    {
        $id = DB::uuid();
        DB::execute('INSERT INTO key_types (id, name) VALUES (?, ?)', [$id, $data['name']]);
        return $id;
    }

    public static function update(string $id, array $data): bool
    {
        return DB::execute('UPDATE key_types SET name = ? WHERE id = ?', [$data['name'], $id]) > 0;
    }

    public static function setActive(string $id, bool $active): bool
    {
        return DB::execute('UPDATE key_types SET is_active = ? WHERE id = ?', [$active, $id]) > 0;
    }

    /** True if any non-archived key still references this key type. */
    public static function isInUse(string $id): bool
    {
        $row = DB::fetchOne(
            'SELECT 1 AS x FROM keys WHERE key_type_id = ? AND is_archived = false LIMIT 1',
            [$id]
        );
        return $row !== null;
    }

    /** Hard delete — only permitted when nothing currently references this key type. */
    public static function delete(string $id): bool
    {
        return DB::execute('DELETE FROM key_types WHERE id = ?', [$id]) > 0;
    }

    public static function validate(array $data): array
    {
        $errors = [];
        if (empty($data['name'])) {
            $errors[] = 'Key type name is required';
        }
        return $errors;
    }
}
