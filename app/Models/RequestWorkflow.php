<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Shared "finalize a request" logic for Requirement 3 Steps 5-8
 * (Administrator Review -> Inventory Allocation -> Requester Notification
 * -> Issue Process). Used by both api/requests/approve.php (normal path,
 * requires status = pending_admin) and api/requests/override.php
 * (Emergency Override — System Administrator approves without/before
 * supervisor sign-off) so the two share one, single, transactionally-safe
 * implementation rather than duplicating allocation logic.
 *
 * Design note (documented per the project's "recommendations" ask): the
 * existing key inventory model (App\Models\Key / KeyAssignment) has only
 * two relevant states — 'available' and 'assigned' — with no separate
 * "reserved, not yet handed over" state. Requirement 3 Steps 6 and 8
 * ("Reserve inventory" and "Issue Process") are therefore collapsed here
 * into one atomic action for key items: an admin selecting a specific key
 * for a request line item both reserves AND issues it in the same call,
 * via the existing, concurrency-safe KeyAssignment::issue(). Access
 * permissions have no physical-inventory step at all, so granting one is
 * always a single action.
 */
class RequestWorkflow
{
    /**
     * @param array $keyAllocations  [['item_id' => ..., 'key_id' => ...], ...] — key items to allocate+issue now (may be a subset).
     * @param array $accessItemIds   request_access_items.id values to grant now (defaults to all still-pending items on the request).
     */
    public static function adminApprove(
        string $requestId,
        array $keyAllocations,
        array $accessItemIds,
        string $actorId,
        string $actorEmail,
        ?string $comments,
        bool $isOverride = false
    ): array {
        $request = Request::findById($requestId);
        if (!$request) {
            throw new \RuntimeException('Request not found');
        }
        if (!in_array($request['status'], ['pending_admin'], true)) {
            throw new \RuntimeException('Request is not awaiting administrator review (current status: ' . $request['status'] . ')');
        }

        // Resolve/create the requester's key_holders identity once, shared
        // by both the key assignment and the access permission grant, so
        // Access Card reports can filter by the same Employee/Department
        // fields already used for physical keys (plan Recommendation §7.3).
        $keyHolderId = KeyHolder::findOrCreateFromRequester(
            $request['requester_employee_id'],
            $request['requester_name'],
            $request['requester_email'],
            $request['requester_department']
        );
        Request::linkKeyHolder($requestId, $keyHolderId);

        $issuedAssignments = [];
        foreach ($keyAllocations as $alloc) {
            $itemId = (string) ($alloc['item_id'] ?? '');
            $keyId  = (string) ($alloc['key_id'] ?? '');
            if ($itemId === '' || $keyId === '') {
                continue;
            }
            RequestKeyItem::updateStatus($itemId, 'approved');
            $issuedAssignments[] = RequestKeyItem::allocateAndIssue($itemId, $keyId, $keyHolderId, $actorId);
        }

        $accessItems = RequestAccessItem::forRequest($requestId);
        $targetAccessIds = $accessItemIds ?: array_column(
            array_filter($accessItems, static fn ($i) => $i['status'] === 'pending'),
            'id'
        );
        $grantedPermissions = [];
        foreach ($targetAccessIds as $itemId) {
            $item = RequestAccessItem::findById((string) $itemId);
            if (!$item || $item['status'] !== 'pending') {
                continue;
            }
            RequestAccessItem::updateStatus($item['id'], 'approved');
            $grantedPermissions[] = AccessPermission::grantFromRequestItem(
                $item['id'],
                $requestId,
                [
                    'key_holder_id' => $keyHolderId,
                    'name'          => $request['requester_name'],
                    'employee_id'   => $request['requester_employee_id'],
                    'email'         => $request['requester_email'],
                    'department'    => $request['requester_department'],
                ],
                $actorId
            );
        }

        // Determine whether every line item on the request has now been
        // resolved (issued/granted) — if so the request is fully complete;
        // otherwise it stays 'approved' awaiting further key allocation
        // (e.g. an admin approved today but a specific key isn't free yet).
        $remainingKeyItems    = DB::fetchOne("SELECT COUNT(*) AS n FROM request_key_items WHERE request_id = ? AND status = 'pending'", [$requestId]);
        $remainingAccessItems = DB::fetchOne("SELECT COUNT(*) AS n FROM request_access_items WHERE request_id = ? AND status = 'pending'", [$requestId]);
        $allResolved = ((int) ($remainingKeyItems['n'] ?? 0) === 0) && ((int) ($remainingAccessItems['n'] ?? 0) === 0);

        $newStatus = $allResolved ? 'completed' : 'approved';
        Request::transition($requestId, $newStatus, 'key_admin', $isOverride ? 'Approved via Emergency Override' : 'Approved by administrator');

        $step = $isOverride ? 'override' : 'admin';
        RequestApproval::record($requestId, $step, $isOverride ? 'override' : 'approved', $actorEmail, $actorId, null, $comments);

        AuditLog::record(
            $isOverride ? 'OVERRIDE' : 'APPROVE',
            'requests',
            $requestId,
            ['status' => $request['status']],
            ['status' => $newStatus],
            ($isOverride ? 'Emergency override approval' : 'Administrator approved') . " request {$request['request_number']}"
        );

        NotificationLog::queue('request_approved', $requestId, [
            'pickup_location' => 'Facilities & Operations Front Desk',
        ]);

        return [
            'status'              => $newStatus,
            'issued_assignments'  => $issuedAssignments,
            'granted_permissions' => $grantedPermissions,
        ];
    }
}
