<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Handles the physical handover, return, renewal, loss, and damage of
 * keys. Module 00 §3 removes the approval-workflow/request concept
 * entirely — Front Desk staff (Key Administrator / System Administrator)
 * assign keys directly, so the assignment *is* the record. All multi-table
 * writes (key_assignments + keys) run inside a real PDO transaction.
 */
class KeyAssignment
{
    private static function buildFilters(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['status'])) {
            if ($filters['status'] === 'overdue') {
                $where[] = "(ka.status = 'overdue' OR (ka.status = 'active' AND ka.due_date IS NOT NULL AND ka.due_date < CURRENT_DATE))";
            } else {
                $where[]  = 'ka.status = ?';
                $params[] = $filters['status'];
            }
        }
        if (!empty($filters['search'])) {
            $s       = '%' . $filters['search'] . '%';
            $where[] = '(k.key_number ILIKE ? OR kh.name ILIKE ? OR kh.nau_id ILIKE ?)';
            $params  = array_merge($params, [$s, $s, $s]);
        }
        if (!empty($filters['key_id'])) {
            $where[]  = 'ka.key_id = ?';
            $params[] = $filters['key_id'];
        }
        if (!empty($filters['key_holder_id'])) {
            $where[]  = 'ka.key_holder_id = ?';
            $params[] = $filters['key_holder_id'];
        }
        if (!empty($filters['assignment_type'])) {
            $where[]  = 'ka.assignment_type = ?';
            $params[] = $filters['assignment_type'];
        }
        if (!empty($filters['due_today'])) {
            $where[] = "ka.status IN ('active','overdue') AND ka.due_date = CURRENT_DATE";
        }
        if (!empty($filters['id'])) {
            $where[]  = 'ka.id = ?';
            $params[] = $filters['id'];
        }
        if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_from'])) {
            $where[]  = 'ka.issued_at >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'])) {
            $where[]  = 'ka.issued_at <= ?::date + 1';
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['returned_date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['returned_date_from'])) {
            $where[]  = 'ka.returned_at >= ?';
            $params[] = $filters['returned_date_from'];
        }
        if (!empty($filters['returned_date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['returned_date_to'])) {
            $where[]  = 'ka.returned_at <= ?::date + 1';
            $params[] = $filters['returned_date_to'];
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;

        return DB::fetchAll(
            "SELECT ka.*,
                    k.key_number,
                    kt.name AS key_type_name,
                    r.room_number, b.name AS building_name,
                    kh.name AS holder_name, kh.nau_id AS holder_nau_id, kh.email AS holder_email,
                    u_by.display_name  AS issued_by_name,
                    u_rec.display_name AS received_by_name,
                    CASE WHEN ka.status = 'overdue' OR (ka.status = 'active' AND ka.due_date IS NOT NULL AND ka.due_date < CURRENT_DATE)
                         THEN true ELSE false END AS is_overdue,
                    CASE WHEN ka.due_date IS NOT NULL AND (ka.status = 'overdue' OR ka.status = 'active')
                         THEN GREATEST(0, CURRENT_DATE - ka.due_date) ELSE 0 END AS days_overdue
             FROM key_assignments ka
             JOIN keys k               ON k.id  = ka.key_id
             LEFT JOIN key_types kt    ON kt.id = k.key_type_id
             LEFT JOIN rooms r         ON r.id  = k.room_id
             LEFT JOIN buildings b     ON b.id  = k.building_id
             JOIN key_holders kh       ON kh.id = ka.key_holder_id
             LEFT JOIN app_users u_by  ON u_by.id  = ka.issued_by
             LEFT JOIN app_users u_rec ON u_rec.id = ka.received_by
             WHERE {$whereSql}
             ORDER BY ka.issued_at DESC
             LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(array $filters = []): int
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $row = DB::fetchOne(
            "SELECT COUNT(*) AS n
             FROM key_assignments ka
             JOIN keys k         ON k.id  = ka.key_id
             JOIN key_holders kh ON kh.id = ka.key_holder_id
             WHERE {$whereSql}",
            $params
        );
        return (int) ($row['n'] ?? 0);
    }

    public static function findById(string $id): ?array
    {
        $rows = self::all(['id' => $id], 1, 0);
        return $rows[0] ?? null;
    }

    public static function forKey(string $keyId): array
    {
        return self::all(['key_id' => $keyId], 100, 0);
    }

    public static function forHolder(string $holderId): array
    {
        return self::all(['key_holder_id' => $holderId], 100, 0);
    }

    public static function overdue(int $limit = 100): array
    {
        return self::all(['status' => 'overdue'], $limit, 0);
    }

    public static function stats(): array
    {
        return DB::fetchOne(
            "SELECT
               COUNT(*) FILTER (WHERE status = 'active')  AS active,
               COUNT(*) FILTER (WHERE status = 'returned') AS returned,
               COUNT(*) FILTER (WHERE status = 'lost')     AS lost,
               COUNT(*) FILTER (WHERE status = 'damaged')  AS damaged,
               COUNT(*) FILTER (WHERE status = 'overdue' OR (status = 'active' AND due_date IS NOT NULL AND due_date < CURRENT_DATE)) AS overdue,
               COUNT(*) FILTER (WHERE status IN ('active','overdue') AND assignment_type = 'temporary') AS temporary_active,
               COUNT(*) FILTER (WHERE status IN ('active','overdue') AND due_date = CURRENT_DATE) AS due_today,
               COUNT(*)                                    AS total
             FROM key_assignments"
        ) ?? [];
    }

    /** Active/overdue temporary assignments due today — feeds the dashboard's "Due Today" table (§2/§3). */
    public static function dueToday(int $limit = 25): array
    {
        return self::all(['due_today' => true], $limit, 0);
    }

    /**
     * Module 05 §6 step 1: flip any active temporary assignment past its
     * due date to status='overdue'. Returns the number of rows flipped.
     * Idempotent — re-running only affects rows still literally 'active'.
     */
    public static function flipOverdueAssignments(): int
    {
        return DB::execute(
            "UPDATE key_assignments
             SET status = 'overdue', updated_at = NOW()
             WHERE status = 'active' AND assignment_type = 'temporary'
               AND due_date IS NOT NULL AND due_date < CURRENT_DATE"
        );
    }

    /**
     * Active temporary assignments due within the next N days (not yet
     * overdue) — feeds the reminders cron's Return Reminder step (§6 step 2).
     */
    public static function dueWithin(int $days): array
    {
        return DB::fetchAll(
            "SELECT ka.*, k.key_number, kh.name AS holder_name, kh.email AS holder_email
             FROM key_assignments ka
             JOIN keys k ON k.id = ka.key_id
             JOIN key_holders kh ON kh.id = ka.key_holder_id
             WHERE ka.status = 'active' AND ka.assignment_type = 'temporary'
               AND ka.due_date IS NOT NULL
               AND ka.due_date BETWEEN CURRENT_DATE AND (CURRENT_DATE + (? || ' days')::interval)::date",
            [max(0, $days)]
        );
    }

    /**
     * Overdue assignments — feeds the reminders cron's Overdue Reminder
     * step (§6 step 3). Matches both the pre-flip and post-flip state,
     * same as the 'overdue' status filter used elsewhere.
     */
    public static function currentlyOverdue(): array
    {
        return DB::fetchAll(
            "SELECT ka.*, k.key_number, kh.name AS holder_name, kh.email AS holder_email,
                    GREATEST(0, CURRENT_DATE - ka.due_date) AS days_overdue
             FROM key_assignments ka
             JOIN keys k ON k.id = ka.key_id
             JOIN key_holders kh ON kh.id = ka.key_holder_id
             WHERE ka.due_date IS NOT NULL
               AND (ka.status = 'overdue' OR (ka.status = 'active' AND ka.due_date < CURRENT_DATE))"
        );
    }

    /**
     * Last 12 months of issued/returned/lost counts — feeds the Monthly
     * Statistics report (§2, report list).
     */
    public static function monthlyStats(int $months = 12): array
    {
        return DB::fetchAll(
            "SELECT
                to_char(month, 'YYYY-MM') AS month,
                COALESCE(issued.n, 0)   AS issued,
                COALESCE(returned.n, 0) AS returned,
                COALESCE(lost.n, 0)     AS lost,
                COALESCE(damaged.n, 0)  AS damaged
             FROM generate_series(
                date_trunc('month', CURRENT_DATE) - (? || ' months')::interval,
                date_trunc('month', CURRENT_DATE),
                '1 month'::interval
             ) AS month
             LEFT JOIN (
                SELECT date_trunc('month', issued_at) AS month, COUNT(*) AS n
                FROM key_assignments GROUP BY 1
             ) issued ON issued.month = month
             LEFT JOIN (
                SELECT date_trunc('month', returned_at) AS month, COUNT(*) AS n
                FROM key_assignments WHERE status = 'returned' GROUP BY 1
             ) returned ON returned.month = month
             LEFT JOIN (
                SELECT date_trunc('month', returned_at) AS month, COUNT(*) AS n
                FROM key_assignments WHERE status = 'lost' GROUP BY 1
             ) lost ON lost.month = month
             LEFT JOIN (
                SELECT date_trunc('month', returned_at) AS month, COUNT(*) AS n
                FROM key_assignments WHERE status = 'damaged' GROUP BY 1
             ) damaged ON damaged.month = month
             ORDER BY month",
            [max(0, $months - 1)]
        );
    }

    // ── Issue ────────────────────────────────────────────────────────

    /** Thrown when a key can't be issued because it's no longer available — maps to 409 in the API layer. */
    public static function issue(array $data, string $issuedById): string
    {
        $keyId    = $data['key_id'];
        $holderId = $data['key_holder_id'];

        $key = Key::findById($keyId);
        if (!$key || $key['is_archived']) {
            throw new \RuntimeException('Key not found');
        }

        $holder = KeyHolder::findById($holderId);
        if (!$holder || $holder['is_archived']) {
            throw new \InvalidArgumentException('This key holder is archived; restore them first');
        }

        DB::begin();
        try {
            // Module 03 §6/§10: this conditional UPDATE is the concurrency
            // guard. Two near-simultaneous issue requests for the same key
            // will both pass the findById() check above, but only one can
            // win this UPDATE (WHERE status = 'available' is checked and
            // set atomically by Postgres) — the loser sees 0 affected rows
            // and gets a clean "already assigned" error instead of both
            // succeeding and corrupting keys.current_holder_id.
            $claimed = DB::execute(
                "UPDATE keys SET status = 'assigned', current_holder_id = ?, updated_at = NOW() WHERE id = ? AND status = 'available'",
                [$holderId, $keyId]
            ) > 0;

            if (!$claimed) {
                DB::rollback();
                $current = Key::findById($keyId);
                throw new AlreadyAssignedException(
                    'This key is already assigned' . (!empty($current['current_holder_name']) ? ' to ' . $current['current_holder_name'] : '')
                );
            }

            $id = DB::uuid();
            DB::execute(
                'INSERT INTO key_assignments
                    (id, key_id, key_holder_id, assignment_type, status, issued_by, issued_at, due_date, condition_out, notes)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)',
                [
                    $id,
                    $keyId,
                    $holderId,
                    $data['assignment_type'],
                    'active',
                    $issuedById,
                    !empty($data['due_date']) ? $data['due_date'] : null,
                    $data['condition_out'] ?? 'good',
                    $data['notes'] ?? null,
                ]
            );

            DB::commit();
            return $id;
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollback();
            }
            throw $e;
        }
    }

    // ── Return ───────────────────────────────────────────────────────

    public static function processReturn(string $assignmentId, array $data, string $receivedById): bool
    {
        $assignment = DB::fetchOne(
            "SELECT * FROM key_assignments WHERE id = ? AND status IN ('active','overdue')",
            [$assignmentId]
        );
        if (!$assignment) {
            throw new \RuntimeException('Assignment not found or already closed');
        }

        DB::begin();
        try {
            DB::execute(
                "UPDATE key_assignments
                 SET status = 'returned', returned_at = NOW(), condition_in = ?, received_by = ?, notes = COALESCE(notes || E'\\n', '') || ?, updated_at = NOW()
                 WHERE id = ?",
                [
                    $data['condition_in'] ?? 'good',
                    $receivedById,
                    $data['return_notes'] ?? '',
                    $assignmentId,
                ]
            );

            Key::setStatus($assignment['key_id'], 'available', null);

            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    // ── Renew ────────────────────────────────────────────────────────

    public static function renew(string $assignmentId, ?string $newDueDate): bool
    {
        $assignment = DB::fetchOne(
            "SELECT * FROM key_assignments WHERE id = ? AND status IN ('active','overdue')",
            [$assignmentId]
        );
        if (!$assignment) {
            throw new \RuntimeException('Assignment not found or already closed');
        }
        if ($assignment['assignment_type'] !== 'temporary') {
            throw new \InvalidArgumentException('Permanent assignments do not have a due date to renew.');
        }
        if (empty($newDueDate)) {
            throw new \InvalidArgumentException('A new due date is required to renew.');
        }
        if ($assignment['due_date'] && $newDueDate <= $assignment['due_date']) {
            throw new \InvalidArgumentException('The new due date must be after the current due date (' . $assignment['due_date'] . ').');
        }

        return DB::execute(
            "UPDATE key_assignments SET status = 'active', due_date = ?, renewed_count = renewed_count + 1, updated_at = NOW() WHERE id = ?",
            [$newDueDate, $assignmentId]
        ) > 0;
    }

    // ── Lost / Damaged ───────────────────────────────────────────────

    public static function markLost(string $assignmentId, string $notes, string $receivedById): bool
    {
        $assignment = DB::fetchOne(
            "SELECT * FROM key_assignments WHERE id = ? AND status IN ('active','overdue')",
            [$assignmentId]
        );
        if (!$assignment) {
            throw new \RuntimeException('Assignment not found or already closed');
        }

        DB::begin();
        try {
            DB::execute(
                "UPDATE key_assignments
                 SET status = 'lost', returned_at = NOW(), received_by = ?, notes = COALESCE(notes || E'\\n', '') || ?, updated_at = NOW()
                 WHERE id = ?",
                [$receivedById, $notes, $assignmentId]
            );

            // Lost keys never come back — the physical key record is
            // retired entirely rather than freed for reissue.
            Key::setStatus($assignment['key_id'], 'lost', null);

            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    public static function markDamaged(string $assignmentId, string $notes, string $receivedById, bool $returnedToService): bool
    {
        $assignment = DB::fetchOne(
            "SELECT * FROM key_assignments WHERE id = ? AND status IN ('active','overdue')",
            [$assignmentId]
        );
        if (!$assignment) {
            throw new \RuntimeException('Assignment not found or already closed');
        }

        DB::begin();
        try {
            DB::execute(
                "UPDATE key_assignments
                 SET status = 'damaged', returned_at = NOW(), condition_in = 'damaged', received_by = ?,
                     notes = COALESCE(notes || E'\\n', '') || ?, updated_at = NOW()
                 WHERE id = ?",
                [$receivedById, $notes, $assignmentId]
            );

            // A damaged key may still be usable (returned_to_service) or
            // may need to be pulled from circulation entirely.
            Key::setStatus($assignment['key_id'], $returnedToService ? 'available' : 'damaged', null);

            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    // ── Validation ───────────────────────────────────────────────────

    public static function validateIssue(array $data): array
    {
        $errors = [];
        if (empty($data['key_id'])) {
            $errors[] = 'Key selection is required';
        }
        if (empty($data['key_holder_id'])) {
            $errors[] = 'Key holder is required';
        }
        if (empty($data['assignment_type']) || !in_array($data['assignment_type'], ['permanent', 'temporary'], true)) {
            $errors[] = 'Assignment type must be permanent or temporary';
        }
        if (($data['assignment_type'] ?? '') === 'temporary') {
            if (empty($data['due_date'])) {
                $errors[] = 'A due date is required for temporary assignments';
            } elseif ($data['due_date'] <= date('Y-m-d')) {
                $errors[] = 'The due date must be in the future';
            }
        }
        return $errors;
    }

    public static function validateReturn(array $data): array
    {
        $errors = [];
        if (empty($data['assignment_id'])) {
            $errors[] = 'Assignment reference is required';
        }
        return $errors;
    }
}
