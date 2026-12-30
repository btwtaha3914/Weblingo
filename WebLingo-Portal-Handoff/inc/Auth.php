<?php

/**
 * One shared sign-in (TOOL_USERNAME + TOOL_PASSWORD) protects the tool; there
 * are no separate user accounts. Also keeps small helpers for the pipeline.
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
            return false;
        }
        if (!empty($_SESSION['tool_unlocked']) && hash_equals(self::sessionMark(), (string) $_SESSION['tool_unlocked'])) {
            return true;
        }
        // The Node CLI sends the password in a header instead of a session.
        if (!empty($_SERVER['HTTP_X_WEBLINGO_PASSWORD'])) {
            static $header = null;
            if ($header === null) {
                $header = !self::tooManyFailures() && hash_equals(TOOL_PASSWORD, (string) $_SERVER['HTTP_X_WEBLINGO_PASSWORD']);
                if (!$header) self::recordFailure();
            }
            return $header;
        }
        return false;
    }

    public static function unlock($username, $password)
    {
        if (TOOL_PASSWORD === '' || self::tooManyFailures()) {
            return false;
        }
        $nameOk = TOOL_USERNAME === '' || hash_equals(strtolower(TOOL_USERNAME), strtolower(trim((string) $username)));
        if (hash_equals(TOOL_PASSWORD, (string) $password) && $nameOk) {
            session_regenerate_id(true);
            $_SESSION['tool_unlocked'] = self::sessionMark();
            @unlink(self::failureFile());
            return true;
        }
        self::recordFailure();
        return false;
    }

    /** Changing the login or password signs everybody out. */
    public static function sessionMark($username = TOOL_USERNAME, $password = TOOL_PASSWORD)
    {
        return hash('sha256', strtolower($username) . "\n" . $password);
    }

    /** 10 wrong passwords from one address: wait until 15 minutes have passed. */
    public static function tooManyFailures()
    {
        return count(self::failures()) >= 10;
    }

    private static function failures()
    {
        $times = json_decode((string) @file_get_contents(self::failureFile()), true);
        return array_values(array_filter(is_array($times) ? $times : array(), function ($t) { return $t > time() - 900; }));
    }

    private static function recordFailure()
    {
        if (self::tooManyFailures()) return;
        @file_put_contents(self::failureFile(), json_encode(array_merge(self::failures(), array(time()))), LOCK_EX);
    }

    private static function failureFile()
    {
        // REMOTE_ADDR, not X-Forwarded-For: a visitor can make that header up.
        // On Vercel everyone shares one REMOTE_ADDR; Vercel itself sets X-Real-Ip.
        $from = getenv('VERCEL') ? 'HTTP_X_REAL_IP' : 'REMOTE_ADDR';
        $address = isset($_SERVER[$from]) ? $_SERVER[$from] : '';
        return sys_get_temp_dir() . '/weblingo-login-' . hash('sha256', __DIR__ . '|' . $address) . '.json';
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
