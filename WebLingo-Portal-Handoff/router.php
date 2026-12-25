<?php
/**
 * Router for PHP's built-in development server only:
 *   php -S 127.0.0.1:8080 router.php
 * On cPanel/Apache, .htaccess does the same job.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(inc|views|sql|cli|node_modules|\.git)(/|$)|^/config|\.md$|/\.ht#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
$file = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $path);
if ($path !== '/' && is_file($file)) {
    return false;
}
require __DIR__ . '/index.php';
