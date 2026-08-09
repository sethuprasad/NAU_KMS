<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Staff account model (System Administrator | Key Administrator).
 * Replaces the old User + Role + permissions-matrix trio — Module 00 §3/§6
 * simplifies to exactly two fixed roles with no per-module permission rows,
 * so role checks are plain string comparisons (see App\Helpers\Auth).
 *
 * Per project architecture, PDO is the only database access layer for CRUD.
 */
class AppUser
{
    // 'supervisor' added by the Access Card Module / Request Workflow
    // (migration 015 widened the app_users_role_check CHECK constraint to
    // match). Supervisors can log in to see their own approval queue
    // (pages/my-approvals.php) but have no access to Inventory, Users, or
    // Settings — see partials/sidebar.php's role-gated $nav arrays.
    public const ROLES = ['system_admin', 'key_admin', 'supervisor'];

    // ── Reads ────────────────────────────────────────────────────────

    public static function findBySsoSubject(string $ssoSubject): ?array
    {
        return DB::fetchOne('SELECT * FROM app_users WHERE sso_subject = ?', [$ssoSubject]);
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM app_users WHERE id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return DB::fetchOne('SELECT * FROM app_users WHERE email = ?', [$email]);
    }

    private static function buildFilters(string $search, ?string $role, ?bool $isActive): array
    {
        $where  = ['1=1'];
        $params = [];

        if ($search !== '') {
            $where[]  = '(email ILIKE ? OR display_name ILIKE ?)';
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }
        if ($role !== null && $role !== '') {
            $where[]  = 'role = ?';
            $params[] = $role;
        }
        if ($isActive !== null) {
            $where[]  = 'is_active = ?';
            $params[] = $isActive;
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(int $limit = 25, int $offset = 0, string $search = '', ?string $role = null, ?bool $isActive = null): array
    {
        [$whereSql, $params] = self::buildFilters($search, $role, $isActive);
        $params[] = $limit;
        $params[] = $offset;

        return DB::fetchAll(
            "SELECT * FROM app_users WHERE {$whereSql} ORDER BY display_name LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(string $search = '', ?string $role = null, ?bool $isActive = null): int
    {
        [$whereSql, $params] = self::buildFilters($search, $role, $isActive);
        $row = DB::fetchOne("SELECT COUNT(*) AS n FROM app_users WHERE {$whereSql}", $params);
        return (int) ($row['n'] ?? 0);
    }

    public static function stats(): array
    {
        return DB::fetchOne(
            "SELECT
                COUNT(*)                                          AS total,
                COUNT(*) FILTER (WHERE is_active)                 AS active,
                COUNT(*) FILTER (WHERE NOT is_active)              AS inactive,
                COUNT(*) FILTER (WHERE role = 'system_admin')     AS system_admins,
                COUNT(*) FILTER (WHERE role = 'key_admin')        AS key_admins,
                COUNT(*) FILTER (WHERE role = 'supervisor')       AS supervisors
             FROM app_users"
        ) ?? [];
    }

    /** Active count for a role, optionally excluding one user — used to block removing the last active System Administrator. */
    public static function countActiveByRole(string $role, ?string $excludeUserId = null): int
    {
        $sql    = 'SELECT COUNT(*) AS n FROM app_users WHERE role = ? AND is_active = true';
        $params = [$role];
        if ($excludeUserId !== null) {
            $sql     .= ' AND id != ?';
            $params[] = $excludeUserId;
        }
        $row = DB::fetchOne($sql, $params);
        return (int) ($row['n'] ?? 0);
    }

    // ── Writes ───────────────────────────────────────────────────────

    /** Admin-provisioned account creation (Module 00 §3 — no self-registration). */
    public static function create(array $data): string
    {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO app_users (id, sso_subject, email, display_name, first_name, last_name, role, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['sso_subject'],
                $data['email'],
                $data['display_name'],
                $data['first_name'] ?? null,
                $data['last_name'] ?? null,
                $data['role'],
                $data['is_active'] ?? true,
            ]
        );
        return $id;
    }

    public static function updateLastLogin(string $id, string $displayName): void
    {
        DB::execute(
            'UPDATE app_users SET display_name = ?, last_login_at = NOW(), updated_at = NOW() WHERE id = ?',
            [$displayName, $id]
        );
    }

    public static function updateProfile(string $id, array $data): bool
    {
        return DB::execute(
            'UPDATE app_users SET display_name = ?, first_name = ?, last_name = ?, updated_at = NOW() WHERE id = ?',
            [$data['display_name'], $data['first_name'] ?? null, $data['last_name'] ?? null, $id]
        ) > 0;
    }

    public static function updateRole(string $userId, string $role): bool
    {
        return DB::execute(
            'UPDATE app_users SET role = ?, updated_at = NOW() WHERE id = ?',
            [$role, $userId]
        ) > 0;
    }

    public static function setActive(string $userId, bool $active): bool
    {
        return DB::execute(
            'UPDATE app_users SET is_active = ?, updated_at = NOW() WHERE id = ?',
            [$active, $userId]
        ) > 0;
    }

    // ── Validation ───────────────────────────────────────────────────

    public static function validate(array $data, bool $isCreate = true): array
    {
        $errors = [];
        if (empty($data['display_name'])) {
            $errors[] = 'Display name is required';
        }
        if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email is required';
        }
        if (empty($data['role']) || !in_array($data['role'], self::ROLES, true)) {
            $errors[] = 'Role must be System Administrator or Key Administrator';
        }
        if ($isCreate && empty($errors)) {
            $existing = DB::fetchOne('SELECT id FROM app_users WHERE email = ?', [$data['email']]);
            if ($existing) {
                $errors[] = 'A user with this email already exists';
            }
        }
        return $errors;
    }
}
