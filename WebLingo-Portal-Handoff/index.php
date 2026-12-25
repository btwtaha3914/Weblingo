<?php
/**
 * WebLingo PHP front controller.
 *
 * Apache: .htaccess sends every request that is not a real file here.
 * Local test: php -S 127.0.0.1:8080 index.php
 */

require __DIR__ . '/inc/bootstrap.php';

App::run();
