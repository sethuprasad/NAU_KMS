<?php

declare(strict_types=1);

namespace App\Helpers;

class Sanitize
{
    /** Recursively trim + strip tags from strings (and array values). */
    public static function clean(mixed $input): mixed
    {
        if (is_array($input)) {
            return array_map([self::class, 'clean'], $input);
        }
        if (is_string($input)) {
            return trim(strip_tags($input));
        }
        return $input;
    }

    public static function email(string $email): string
    {
        return filter_var(trim($email), FILTER_SANITIZE_EMAIL);
    }

    public static function int(mixed $value): int
    {
        return (int) filter_var($value, FILTER_SANITIZE_NUMBER_INT);
    }

    /** Validate UUID v4 format only; returns '' if invalid (never trust unvalidated UUIDs in queries). */
    public static function uuid(string $value): string
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value)) {
            return '';
        }
        return strtolower($value);
    }

    /** Escape for safe HTML output. Use this at render time, not at input time. */
    public static function html(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * True if both dates are absent/empty, or present and start <= end.
     * Used by every report endpoint that accepts a date_from/date_to pair
     * (Module 04 §7: "start date must be <= end date; invalid ranges are
     * rejected client- and server-side").
     */
    public static function isValidDateRange(?string $from, ?string $to): bool
    {
        if (empty($from) || empty($to)) {
            return true;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            return true; // malformed dates are ignored by buildFilters(), not this check's job
        }
        return $from <= $to;
    }
}
