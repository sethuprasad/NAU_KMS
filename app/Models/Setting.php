<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Thin wrapper around the `settings` table (renamed from kv_settings in
 * the prototype — Module 00 §6). Values are always stored/returned as
 * plain strings — callers cast as needed.
 */
class Setting
{
    public static function get(string $key, ?string $default = null): ?string
    {
        $row = DB::fetchOne('SELECT value FROM settings WHERE key = ?', [$key]);
        return $row['value'] ?? $default;
    }

    public static function all(): array
    {
        $rows = DB::fetchAll('SELECT key, value, updated_at FROM settings ORDER BY key');
        $out  = [];
        foreach ($rows as $r) {
            $out[$r['key']] = $r;
        }
        return $out;
    }

    public static function set(string $key, ?string $value, ?string $updatedBy = null): void
    {
        DB::execute(
            'INSERT INTO settings (key, value, updated_at, updated_by)
             VALUES (?, ?, NOW(), ?)
             ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, updated_at = NOW(), updated_by = EXCLUDED.updated_by',
            [$key, $value, $updatedBy]
        );
    }

    /** Convenience for cron scripts — records "now" as a plain timestamp string. */
    public static function touch(string $key): void
    {
        self::set($key, (new \DateTimeImmutable())->format('c'));
    }
}
