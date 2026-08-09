<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Key Holder directory (Module 00 §4) — a lightweight entity for
 * students/faculty/staff who hold keys, decoupled from app_users (staff
 * accounts). Key holders never log in to this system.
 */
class KeyHolder
{
    private static function buildFilters(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        $where[] = ($filters['include_archived'] ?? false) ? '1=1' : 'is_archived = false';

        if (!empty($filters['search'])) {
            $where[]  = '(name ILIKE ? OR nau_id ILIKE ? OR email ILIKE ?)';
            $s = '%' . $filters['search'] . '%';
            array_push($params, $s, $s, $s);
        }
        if (!empty($filters['classification'])) {
            $where[]  = 'classification = ?';
            $params[] = $filters['classification'];
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;

        return DB::fetchAll(
            "SELECT kh.*,
                    COUNT(ka.id) FILTER (WHERE ka.status = 'active') AS active_key_count
             FROM key_holders kh
             LEFT JOIN key_assignments ka ON ka.key_holder_id = kh.id
             WHERE {$whereSql}
             GROUP BY kh.id
             ORDER BY kh.name
             LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(array $filters = []): int
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $row = DB::fetchOne("SELECT COUNT(*) AS n FROM key_holders WHERE {$whereSql}", $params);
        return (int) ($row['n'] ?? 0);
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM key_holders WHERE id = ?', [$id]);
    }

    /**
     * Access Card Module / Request Workflow support (additive — not part
     * of the original Module 00 design): resolve a request's requester to
     * an existing key_holders row by NAU ID, or create one, so Access
     * Card grants and reports can share the same Employee/Department
     * filtering already used for physical keys. Never archives/updates an
     * existing match — only fills in the identity link.
     */
    public static function findOrCreateFromRequester(string $nauId, string $name, ?string $email, ?string $department): string
    {
        $existing = self::findByNauId($nauId);
        if ($existing) {
            return $existing['id'];
        }
        return self::create([
            'nau_id'         => $nauId,
            'name'           => $name,
            'email'          => $email,
            'department'     => $department,
            'classification' => 'staff', // reasonable default for portal requesters; adjustable later by an admin
        ]);
    }

    public static function findByNauId(string $nauId): ?array
    {
        return DB::fetchOne('SELECT * FROM key_holders WHERE nau_id = ?', [$nauId]);
    }

    /** For quick-pick dropdowns in the issuance modal — active holders only. */
    public static function activeList(string $search = ''): array
    {
        $where  = ['is_archived = false'];
        $params = [];
        if ($search !== '') {
            $where[]  = '(name ILIKE ? OR nau_id ILIKE ?)';
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }
        return DB::fetchAll(
            'SELECT id, nau_id, name, email, classification FROM key_holders WHERE ' . implode(' AND ', $where) . ' ORDER BY name LIMIT 50',
            $params
        );
    }

    public static function create(array $data): string
    {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO key_holders (id, nau_id, name, email, phone, department, classification)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $id,
                $data['nau_id'],
                $data['name'],
                $data['email'] ?? null,
                $data['phone'] ?? null,
                $data['department'] ?? null,
                $data['classification'],
            ]
        );
        return $id;
    }

    public static function update(string $id, array $data): bool
    {
        return DB::execute(
            'UPDATE key_holders SET nau_id = ?, name = ?, email = ?, phone = ?, department = ?, classification = ?, updated_at = NOW()
             WHERE id = ? AND is_archived = false',
            [
                $data['nau_id'],
                $data['name'],
                $data['email'] ?? null,
                $data['phone'] ?? null,
                $data['department'] ?? null,
                $data['classification'],
                $id,
            ]
        ) > 0;
    }

    public static function archive(string $id): bool
    {
        return DB::execute(
            'UPDATE key_holders SET is_archived = true, updated_at = NOW() WHERE id = ? AND is_archived = false',
            [$id]
        ) > 0;
    }

    public static function restore(string $id): bool
    {
        return DB::execute(
            'UPDATE key_holders SET is_archived = false, updated_at = NOW() WHERE id = ? AND is_archived = true',
            [$id]
        ) > 0;
    }

    /** True if this holder currently has any active/overdue key assignments. */
    public static function hasActiveAssignments(string $id): bool
    {
        $row = DB::fetchOne(
            "SELECT id FROM key_assignments WHERE key_holder_id = ? AND status IN ('active','overdue') LIMIT 1",
            [$id]
        );
        return $row !== null;
    }

    public static function validate(array $data, bool $isCreate = true, ?string $currentId = null): array
    {
        $errors = [];
        if (empty($data['nau_id'])) {
            $errors[] = 'NAU ID is required';
        }
        if (empty($data['name'])) {
            $errors[] = 'Name is required';
        }
        if (empty($data['classification']) || !in_array($data['classification'], ['student', 'faculty', 'staff'], true)) {
            $errors[] = 'Classification must be student, faculty, or staff';
        }
        if (empty($errors) && !empty($data['nau_id'])) {
            $existing = DB::fetchOne('SELECT id FROM key_holders WHERE nau_id = ?', [$data['nau_id']]);
            if ($existing && ($isCreate || $existing['id'] !== $currentId)) {
                $errors[] = 'A key holder with this NAU ID already exists';
            }
        }
        return $errors;
    }
}
