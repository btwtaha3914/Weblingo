<?php

/**
 * The tool has no user accounts. This class keeps the small helpers the
 * pipeline needs, plus an optional shared password (TOOL_PASSWORD).
 */
class Auth
{
    public static function id()
    {
        return null;
    }

    public static function check()
    {
        return self::toolUnlocked();
    }

    public static function toolUnlocked()
    {
        if (TOOL_PASSWORD === '') {
            return true;
        }
        // The Node CLI sends the password in a header instead of a session.
        if (!empty($_SERVER['HTTP_X_WEBLINGO_PASSWORD']) && hash_equals(TOOL_PASSWORD, (string) $_SERVER['HTTP_X_WEBLINGO_PASSWORD'])) {
            return true;
        }
        return !empty($_SESSION['tool_unlocked']) && hash_equals((string) $_SESSION['tool_unlocked'], hash('sha256', TOOL_PASSWORD));
    }

    public static function unlock($password)
    {
        if (TOOL_PASSWORD !== '' && hash_equals(TOOL_PASSWORD, (string) $password)) {
            session_regenerate_id(true);
            $_SESSION['tool_unlocked'] = hash('sha256', TOOL_PASSWORD);
            return true;
        }
        return false;
    }

    public static function lock()
    {
        unset($_SESSION['tool_unlocked']);
    }

    public static function clientIp()
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return substr(trim($parts[0]), 0, 45);
        }
        return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;
    }

    public static function hashSourceText($text)
    {
        $normalized = preg_replace('/\s+/u', ' ', trim((string) $text));
        return hash('sha256', $normalized);
    }

    public static function hashPassword($password)
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }
}
