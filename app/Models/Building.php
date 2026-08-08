<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * buildings lookup table. Per project architecture, PDO only.
 *
 * Module 02 §6: buildings cannot be hard-deleted while in use by any room
 * or key — the only "removal" action offered is deactivation
 * (is_active = false). Deactivated buildings are hidden from the
 * dropdowns used to create new rooms/keys, but remain visible (and their
 * name still resolves) on any existing room/key that already references
 * them.
 */
class Building
{
    /** Full list, active and inactive — used by the System Admin lookup management screen. */
    public static function all(): array
    {
        return DB::fetchAll('SELECT * FROM buildings ORDER BY name');
    }

    /** Active-only list — used by Add/Edit Room and Add/Edit Key dropdowns. */
    public static function activeList(): array
    {
        return DB::fetchAll('SELECT * FROM buildings WHERE is_active = true ORDER BY name');
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM buildings WHERE id = ?', [$id]);
    }

    public static function create(array $data): string
    {
        $id = DB::uuid();
        DB::execute('INSERT INTO buildings (id, name, code) VALUES (?, ?, ?)', [$id, $data['name'], $data['code'] ?? null]);
        return $id;
    }

    public static function update(string $id, array $data): bool
    {
        return DB::execute('UPDATE buildings SET name = ?, code = ? WHERE id = ?', [$data['name'], $data['code'] ?? null, $id]) > 0;
    }

    public static function setActive(string $id, bool $active): bool
    {
        return DB::execute('UPDATE buildings SET is_active = ? WHERE id = ?', [$active, $id]) > 0;
    }

    /** True if any non-archived room or key still references this building. */
    public static function isInUse(string $id): bool
    {
        $row = DB::fetchOne(
            "SELECT 1 AS x WHERE EXISTS (SELECT 1 FROM rooms WHERE building_id = ? AND is_archived = false)
                             OR EXISTS (SELECT 1 FROM keys  WHERE building_id = ? AND is_archived = false)",
            [$id, $id]
        );
        return $row !== null;
    }

    /** Hard delete — only permitted when nothing currently references this building. */
    public static function delete(string $id): bool
    {
        return DB::execute('DELETE FROM buildings WHERE id = ?', [$id]) > 0;
    }

    public static function validate(array $data): array
    {
        $errors = [];
        if (empty($data['name'])) {
            $errors[] = 'Building name is required';
        }
        return $errors;
    }
}
