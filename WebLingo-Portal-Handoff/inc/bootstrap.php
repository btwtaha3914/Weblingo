<?php

define('WEBLINGO_LOADED', true);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/Languages.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Response.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PostgresSql.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Segments.php';
require_once __DIR__ . '/TranslationEngine.php';
require_once __DIR__ . '/Extractor.php';
require_once __DIR__ . '/PortalSession.php';
require_once __DIR__ . '/Scope.php';
require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/Pipeline.php';
require_once __DIR__ . '/Installer.php';
require_once __DIR__ . '/ScriptBuilder.php';
require_once __DIR__ . '/Images.php';
require_once __DIR__ . '/LiveTranslate.php';
require_once __DIR__ . '/Setup.php';
require_once __DIR__ . '/View.php';
require_once __DIR__ . '/App.php';

error_reporting(DEBUG ? E_ALL : E_ALL & ~E_NOTICE & ~E_DEPRECATED);
ini_set('display_errors', DEBUG ? '1' : '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    // PHP session cookie is separate from the signed WebLingo auth token.
    session_name('weblingo_tool');
    if (getenv('VERCEL') && (DATABASE_URL !== '' || getenv('DB_HOST'))) {
        require_once __DIR__ . '/DatabaseSession.php';
        DatabaseSession::register();
    }
    session_start();
}

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        error_log('[weblingo] ' . $error['message'] . ' in ' . $error['file'] . ':' . $error['line']);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        if (!defined('WEBLINGO_ERROR_SENT')) {
            define('WEBLINGO_ERROR_SENT', true);
            echo json_encode(array('error' => 'Internal server error'), JSON_UNESCAPED_UNICODE);
        }
    }
});
