<?php
/**
 * WebLingo Translator: configuration.
 *
 * Do NOT put real passwords in this file. Copy config.local.example.php to
 * config.local.php (it is ignored by git and blocked from the web) and set
 * your values there. Environment variables also work.
 *
 * Priority: config.local.php  >  environment variable  >  default below.
 */

if (!defined('WEBLINGO_LOADED')) {
    exit('Direct access is not allowed.');
}

$GLOBALS['WEBLINGO_LOCAL_CONFIG'] = array();
if (is_file(__DIR__ . '/config.local.php')) {
    $local = require __DIR__ . '/config.local.php';
    if (is_array($local)) {
        $GLOBALS['WEBLINGO_LOCAL_CONFIG'] = $local;
    }
}

// No config.local.php and no environment settings yet: the first visit shows
// the Setup page, which tests the details and writes config.local.php.
define('SETUP_NEEDED', !is_file(__DIR__ . '/config.local.php') && getenv('DB_NAME') === false && getenv('DATABASE_URL') === false);

function cfg($name, $default = '')
{
    $local = $GLOBALS['WEBLINGO_LOCAL_CONFIG'];
    if (array_key_exists($name, $local)) {
        return $local[$name];
    }
    $env = getenv($name);
    return $env === false ? $default : $env;
}

function cfg_bool($name, $default = false)
{
    $value = cfg($name, $default ? 'true' : 'false');
    return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN);
}

// --- MySQL (create the database + user in cPanel > MySQL Databases) -------
define('DB_HOST', cfg('DB_HOST', 'localhost'));
define('DB_PORT', (string) cfg('DB_PORT', '3306'));
define('DB_NAME', cfg('DB_NAME', 'weblingo'));
define('DB_USER', cfg('DB_USER', 'root'));
define('DB_PASS', (string) cfg('DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');
// Supabase or another PostgreSQL server: postgresql://user:password@host:port/db
// When set, it is used instead of the MySQL settings above.
define('DATABASE_URL', trim((string) cfg('DATABASE_URL', '')));

// --- Tool ------------------------------------------------------------------
// Public address of this tool, e.g. https://translate.yourcompany.com
// (no trailing slash). Leave empty to detect it from the request.
define('APP_URL', rtrim((string) cfg('APP_URL', ''), '/'));
define('APP_NAME', 'WebLingo Translator');
define('APP_ENV', cfg('APP_ENV', 'production'));
define('DEBUG', cfg_bool('APP_DEBUG', false));
// The sign-in page (/login) asks for these before the tool (/tool) opens.
// Without a password nobody can sign in; an empty TOOL_USERNAME asks for the
// password only. The website and the widget files are always public.
define('TOOL_USERNAME', trim((string) cfg('TOOL_USERNAME', '')));
define('TOOL_PASSWORD', (string) cfg('TOOL_PASSWORD', ''));
// Optional: shown on the website for people who need a login.
define('CONTACT_EMAIL', trim((string) cfg('CONTACT_EMAIL', '')));

// --- Translation engine (your LibreTranslate server) -----------------------
define('LIBRETRANSLATE_URL', rtrim((string) cfg('LIBRETRANSLATE_URL', 'http://117.102.7.15:8089'), '/'));
define('LIBRETRANSLATE_API_KEY', trim((string) cfg('LIBRETRANSLATE_API_KEY', '')));
define('LIBRETRANSLATE_TIMEOUT', (int) cfg('LIBRETRANSLATE_TIMEOUT', 20));

// --- Crawling --------------------------------------------------------------
define('MAX_PAGES_PER_SITE', (int) cfg('MAX_PAGES_PER_SITE', 50));
define('EXTRACTION_TIMEOUT', (int) cfg('EXTRACTION_TIMEOUT_MS', 8000));
define('EXTRACTION_MAX_SIZE', (int) cfg('EXTRACTION_MAX_SIZE_BYTES', 5242880));
// Allow scanning sites on private/LAN addresses (only for internal testing).
define('ALLOW_PRIVATE_IPS', cfg_bool('ALLOW_PRIVATE_IPS', false));
define('EXTRACTION_ALLOWED_PRIVATE_HOSTS', (string) cfg('EXTRACTION_ALLOWED_PRIVATE_HOSTS', ''));

// --- Widget ----------------------------------------------------------------
// Text on a page that has no translation yet (pages not scanned, news added
// later) is translated the first time a visitor views it, then saved.
define('LIVE_TRANSLATE', cfg_bool('LIVE_TRANSLATE', true));
// Safety limit per website per day (characters sent to LibreTranslate).
define('LIVE_TRANSLATE_DAILY_CHARS', (int) cfg('LIVE_TRANSLATE_DAILY_CHARS', 300000));
// true = the widget only works on the domains saved for each website.
define('WIDGET_REQUIRE_DOMAINS', cfg_bool('WIDGET_REQUIRE_DOMAINS', false));

// Kept for compatibility with the translation pipeline (no user accounts).
define('REQUIRE_AUTH', false);
define('ALLOW_DB_RESET', false);

date_default_timezone_set('UTC');
