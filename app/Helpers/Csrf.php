<?php

declare(strict_types=1);

namespace App\Helpers;

class Csrf
{
    private const TOKEN_KEY = '_csrf_token';

    public static function generate(): string
    {
        if (empty($_SESSION[self::TOKEN_KEY])) {
            $_SESSION[self::TOKEN_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::TOKEN_KEY];
    }

    public static function token(): string
    {
        return self::generate();
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::generate() . '">';
    }

    /** Validate the CSRF token on the current request and halt with 403 JSON if invalid. */
    public static function verify(): void
    {
        $token = $_POST['_csrf']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? '';

        if (!hash_equals($_SESSION[self::TOKEN_KEY] ?? '', $token)) {
            http_response_code(419);
            header('Content-Type: application/json');
            die(json_encode(['success' => false, 'data' => null, 'message' => 'Please refresh and try again', 'errors' => []]));
        }
    }

    public static function metaTag(): string
    {
        return '<meta name="csrf-token" content="' . self::generate() . '">';
    }
}
