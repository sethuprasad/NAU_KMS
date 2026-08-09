<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Single-use, expiring tokens that let a Supervisor approve/reject/
 * request-more-info from an emailed link (Requirement 3 Step 2/3) WITHOUT
 * needing a login session. Per the implementation plan's risk mitigation:
 * the raw token is cryptographically random (not a guessable sequential
 * ID), only its SHA-256 hash is ever persisted (a leaked DB dump can't be
 * replayed), and consumption is a single atomic UPDATE guarded by
 * `used_at IS NULL` so two near-simultaneous clicks on the same link
 * can't both succeed (mirrors the concurrency-guard pattern already used
 * by KeyAssignment::issue()).
 */
class RequestApprovalToken
{
    private const TTL_SECONDS = 7 * 24 * 60 * 60; // 7 days — matches a typical approval SLA

    /** Issue a new token for a request and return the RAW token (only ever shown once, in the email link). */
    public static function issue(string $requestId, string $purpose = 'supervisor'): string
    {
        $raw  = bin2hex(random_bytes(32));
        $hash = hash('sha256', $raw);

        DB::execute(
            'INSERT INTO request_approval_tokens (id, request_id, token_hash, purpose, expires_at)
             VALUES (?, ?, ?, ?, NOW() + (? || \' seconds\')::interval)',
            [DB::uuid(), $requestId, $hash, $purpose, self::TTL_SECONDS]
        );

        return $raw;
    }

    /** Look up (without consuming) a raw token. Returns the token row + request_id, or null if invalid/expired/used. */
    public static function verify(string $rawToken): ?array
    {
        $hash = hash('sha256', $rawToken);
        return DB::fetchOne(
            'SELECT * FROM request_approval_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
            [$hash]
        );
    }

    /** Atomically mark a token used. Returns true only for the FIRST caller — guards against double-submit/replay. */
    public static function consume(string $rawToken): bool
    {
        $hash = hash('sha256', $rawToken);
        $affected = DB::execute(
            'UPDATE request_approval_tokens SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
            [$hash]
        );
        return $affected > 0;
    }
}
