<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * The Access Card Module / Public Request Portal "requests" header table
 * (Requirement 2 Page 1, Requirement 3). This is an ADDITIVE workflow that
 * sits alongside — and, on approval, hands off into — the existing direct
 * key-issuance path (App\Models\KeyAssignment::issue()) and the new
 * App\Models\AccessPermission grant table. It never modifies
 * key_assignments/keys directly; see App\Models\RequestKeyItem for that
 * handoff.
 */
class Request
{
    public const STATUSES = [
        'submitted', 'pending_supervisor', 'supervisor_approved', 'rejected',
        'pending_admin', 'more_info_requested', 'approved', 'key_ready',
        'card_ready', 'completed', 'closed',
    ];

    /** REQ-YYYY-NNNNNN, sequential within the calendar year. Retries once on a unique-collision race. */
    public static function generateRequestNumber(): string
    {
        $year = date('Y');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $row = DB::fetchOne(
                "SELECT COUNT(*) AS n FROM requests WHERE request_number LIKE ?",
                ["REQ-{$year}-%"]
            );
            $seq = ((int) ($row['n'] ?? 0)) + 1 + $attempt;
            $candidate = sprintf('REQ-%s-%06d', $year, $seq);
            $exists = DB::fetchOne('SELECT 1 AS x FROM requests WHERE request_number = ?', [$candidate]);
            if (!$exists) {
                return $candidate;
            }
        }
        // Extremely unlikely fallback — still unique, just less pretty.
        return 'REQ-' . $year . '-' . strtoupper(substr(DB::uuid(), 0, 8));
    }

    /**
     * Create a request header + its key/access line items + attachments in
     * one transaction (Requirement 3 Step 1). Returns the new request row.
     */
    public static function create(array $data, array $keyItems, array $accessItems, array $attachments = []): array
    {
        $requestNumber = self::generateRequestNumber();
        $id            = DB::uuid();

        DB::begin();
        try {
            DB::execute(
                'INSERT INTO requests (
                    id, request_number, request_type, status,
                    requester_name, requester_employee_id, requester_email, requester_phone,
                    requester_department, requester_job_title,
                    supervisor_name, supervisor_email,
                    reason, business_justification, required_start_date, required_end_date,
                    duration_type, urgency, agreement_accepted, agreement_signature, submitted_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [
                    $id, $requestNumber, $data['request_type'], 'submitted',
                    $data['requester_name'], $data['requester_employee_id'], $data['requester_email'], $data['requester_phone'] ?? null,
                    $data['requester_department'] ?? null, $data['requester_job_title'] ?? null,
                    $data['supervisor_name'], $data['supervisor_email'],
                    $data['reason'] ?? null, $data['business_justification'] ?? null,
                    $data['required_start_date'] ?: null, $data['required_end_date'] ?: null,
                    $data['duration_type'] ?? 'permanent', $data['urgency'] ?? 'normal',
                    !empty($data['agreement_accepted']), $data['agreement_signature'] ?? null,
                ]
            );

            foreach ($keyItems as $item) {
                DB::execute(
                    'INSERT INTO request_key_items (id, request_id, building_id, room_id, key_type_id, duration_type, start_date, end_date, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        DB::uuid(), $id, $item['building_id'] ?: null, $item['room_id'] ?: null, $item['key_type_id'] ?: null,
                        $item['duration_type'] ?? 'permanent', $item['start_date'] ?: null, $item['end_date'] ?: null, $item['notes'] ?? null,
                    ]
                );
            }

            foreach ($accessItems as $item) {
                DB::execute(
                    'INSERT INTO request_access_items
                        (id, request_id, permission_type_id, building_id, room_id, area_description,
                         is_permanent, start_date, end_date, time_restriction_start, time_restriction_end, weekday_mask, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        DB::uuid(), $id, $item['permission_type_id'] ?: null, $item['building_id'] ?: null, $item['room_id'] ?: null,
                        $item['area_description'] ?? null,
                        !empty($item['is_permanent']), $item['start_date'] ?: null, $item['end_date'] ?: null,
                        $item['time_restriction_start'] ?: null, $item['time_restriction_end'] ?: null,
                        $item['weekday_mask'] ?? null, $item['notes'] ?? null,
                    ]
                );
            }

            foreach ($attachments as $a) {
                DB::execute(
                    'INSERT INTO request_attachments (id, request_id, file_path, original_name, mime_type, size_bytes)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [DB::uuid(), $id, $a['path'], $a['name'], $a['mime_type'] ?? null, $a['size'] ?? null]
                );
            }

            DB::execute(
                'INSERT INTO request_status_history (id, request_id, from_status, to_status, changed_by_role, note)
                 VALUES (?, ?, NULL, ?, ?, ?)',
                [DB::uuid(), $id, 'submitted', 'requester', 'Request submitted through the public portal']
            );

            DB::commit();
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollback();
            }
            throw $e;
        }

        return self::findById($id);
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM requests WHERE id = ?', [$id]);
    }

    public static function findByNumber(string $number): ?array
    {
        return DB::fetchOne('SELECT * FROM requests WHERE request_number = ?', [$number]);
    }

    /**
     * Public status-lookup (Requirement 2 Page 2). Requires the Request
     * Number to match AND (email OR employee ID) to match, so requester 1
     * can never pull up requester 2's record by guessing a request number.
     * Returns null (a generic "not found") on any mismatch — never reveals
     * which specific field was wrong.
     */
    public static function lookupForRequester(string $requestNumber, string $email, string $employeeId): ?array
    {
        return DB::fetchOne(
            'SELECT * FROM requests
             WHERE request_number = ?
               AND LOWER(requester_email) = LOWER(?)
               AND requester_employee_id = ?',
            [$requestNumber, $email, $employeeId]
        );
    }

    private static function buildFilters(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[]  = 'status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['request_type'])) {
            $where[]  = 'request_type = ?';
            $params[] = $filters['request_type'];
        }
        if (!empty($filters['department'])) {
            $where[]  = 'requester_department = ?';
            $params[] = $filters['department'];
        }
        if (!empty($filters['supervisor_email'])) {
            $where[]  = 'LOWER(supervisor_email) = LOWER(?)';
            $params[] = $filters['supervisor_email'];
        }
        if (!empty($filters['duration_type'])) {
            $where[]  = 'duration_type = ?';
            $params[] = $filters['duration_type'];
        }
        if (!empty($filters['search'])) {
            $s       = '%' . $filters['search'] . '%';
            $where[] = '(request_number ILIKE ? OR requester_name ILIKE ? OR requester_email ILIKE ? OR requester_employee_id ILIKE ?)';
            $params  = array_merge($params, [$s, $s, $s, $s]);
        }
        if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_from'])) {
            $where[]  = 'submitted_at >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'])) {
            $where[]  = 'submitted_at <= ?::date + 1';
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['pending_only'])) {
            $where[] = "status NOT IN ('completed','closed','rejected')";
        }

        return [implode(' AND ', $where), $params];
    }

    public static function all(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;
        return DB::fetchAll(
            "SELECT * FROM requests WHERE {$whereSql} ORDER BY submitted_at DESC LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function count(array $filters = []): int
    {
        [$whereSql, $params] = self::buildFilters($filters);
        $row = DB::fetchOne("SELECT COUNT(*) AS n FROM requests WHERE {$whereSql}", $params);
        return (int) ($row['n'] ?? 0);
    }

    /** Full detail bundle for the request-detail admin page / public status page. */
    public static function withItems(string $id): ?array
    {
        $request = self::findById($id);
        if (!$request) {
            return null;
        }
        $request['key_items']    = RequestKeyItem::forRequest($id);
        $request['access_items'] = RequestAccessItem::forRequest($id);
        $request['approvals']    = RequestApproval::forRequest($id);
        $request['attachments']  = DB::fetchAll('SELECT * FROM request_attachments WHERE request_id = ? ORDER BY uploaded_at', [$id]);
        $request['status_history'] = DB::fetchAll('SELECT * FROM request_status_history WHERE request_id = ? ORDER BY created_at', [$id]);
        return $request;
    }

    /**
     * Transition status + record the public-safe status-history row. Kept
     * separate from request_approvals (the internal narrative) so the
     * public status page never has to filter internal comments out.
     */
    public static function transition(string $id, string $newStatus, string $changedByRole, ?string $publicNote = null): void
    {
        $current = self::findById($id);
        if (!$current) {
            throw new \RuntimeException('Request not found');
        }
        DB::begin();
        try {
            DB::execute('UPDATE requests SET status = ?, updated_at = NOW() WHERE id = ?', [$newStatus, $id]);
            DB::execute(
                'INSERT INTO request_status_history (id, request_id, from_status, to_status, changed_by_role, note)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [DB::uuid(), $id, $current['status'], $newStatus, $changedByRole, $publicNote]
            );
            DB::commit();
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollback();
            }
            throw $e;
        }
    }

    public static function linkKeyHolder(string $id, string $keyHolderId): void
    {
        DB::execute('UPDATE requests SET key_holder_id = ?, updated_at = NOW() WHERE id = ?', [$keyHolderId, $id]);
    }

    public static function stats(): array
    {
        $row = DB::fetchOne(
            "SELECT
                COUNT(*) FILTER (WHERE status = 'pending_supervisor')                         AS supervisor_pending,
                COUNT(*) FILTER (WHERE status = 'pending_admin')                               AS admin_pending,
                COUNT(*) FILTER (WHERE status NOT IN ('completed','closed','rejected'))        AS open_total,
                COUNT(*) FILTER (WHERE status = 'rejected')                                    AS rejected_total,
                COUNT(*) FILTER (WHERE urgency = 'emergency' AND status NOT IN ('completed','closed','rejected')) AS emergency_open
             FROM requests"
        );
        return $row ?: ['supervisor_pending' => 0, 'admin_pending' => 0, 'open_total' => 0, 'rejected_total' => 0, 'emergency_open' => 0];
    }
}
