<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Physical-key line items on a request. Requirement 3 Step 6/8: when an
 * item here is approved and a key is allocated, this class calls the
 * EXISTING App\Models\KeyAssignment::issue() to actually create the
 * key_assignments row and flip keys.status — it never duplicates that
 * concurrency-safe allocation logic itself.
 */
class RequestKeyItem
{
    public static function forRequest(string $requestId): array
    {
        return DB::fetchAll(
            "SELECT rki.*, b.name AS building_name, r.room_number, kt.name AS key_type_name,
                    k.key_number AS allocated_key_number
             FROM request_key_items rki
             LEFT JOIN buildings b ON b.id = rki.building_id
             LEFT JOIN rooms r ON r.id = rki.room_id
             LEFT JOIN key_types kt ON kt.id = rki.key_type_id
             LEFT JOIN keys k ON k.id = rki.allocated_key_id
             WHERE rki.request_id = ?
             ORDER BY rki.created_at",
            [$requestId]
        );
    }

    public static function findById(string $id): ?array
    {
        return DB::fetchOne('SELECT * FROM request_key_items WHERE id = ?', [$id]);
    }

    public static function updateStatus(string $id, string $status): void
    {
        DB::execute('UPDATE request_key_items SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
    }

    public static function update(string $id, array $data): void
    {
        DB::execute(
            'UPDATE request_key_items
             SET building_id = ?, room_id = ?, key_type_id = ?, duration_type = ?, start_date = ?, end_date = ?, notes = ?, updated_at = NOW()
             WHERE id = ?',
            [
                $data['building_id'] ?: null, $data['room_id'] ?: null, $data['key_type_id'] ?: null,
                $data['duration_type'] ?? 'permanent', $data['start_date'] ?: null, $data['end_date'] ?: null,
                $data['notes'] ?? null, $id,
            ]
        );
    }

    public static function addToRequest(string $requestId, array $data): string
    {
        $id = DB::uuid();
        DB::execute(
            'INSERT INTO request_key_items (id, request_id, building_id, room_id, key_type_id, duration_type, start_date, end_date, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id, $requestId, $data['building_id'] ?: null, $data['room_id'] ?: null, $data['key_type_id'] ?: null,
                $data['duration_type'] ?? 'permanent', $data['start_date'] ?: null, $data['end_date'] ?: null, $data['notes'] ?? null,
            ]
        );
        return $id;
    }

    public static function cancel(string $id): void
    {
        self::updateStatus($id, 'cancelled');
    }

    /**
     * Allocate a specific available key to this line item and issue it via
     * the existing KeyAssignment model (Requirement 3 Step 6/8). Throws
     * App\Models\AlreadyAssignedException if the key is no longer available
     * — that exception is already handled uniformly by the API layer.
     */
    public static function allocateAndIssue(string $itemId, string $keyId, string $keyHolderId, string $issuedById): string
    {
        $item = self::findById($itemId);
        if (!$item || $item['status'] !== 'approved') {
            throw new \RuntimeException('This key item is not in an approved, allocatable state');
        }

        $assignmentId = KeyAssignment::issue(
            [
                'key_id'          => $keyId,
                'key_holder_id'   => $keyHolderId,
                'assignment_type' => $item['duration_type'],
                'due_date'        => $item['end_date'],
                'condition_out'   => 'good',
                'notes'           => 'Issued via Access/Key Request workflow',
            ],
            $issuedById
        );

        DB::execute(
            "UPDATE request_key_items SET status = 'issued', allocated_key_id = ?, assignment_id = ?, updated_at = NOW() WHERE id = ?",
            [$keyId, $assignmentId, $itemId]
        );

        return $assignmentId;
    }
}
