<?php
/**
 * Ready-made local settings: the tool opens directly, no Setup page.
 *
 * MySQL on port 3306, user root, password taha1234. If that password is
 * refused (a standard XAMPP has no root password), the empty password is
 * tried automatically.
 * The database "weblingo" is created automatically on the first visit
 * (or import sql/weblingo.sql in phpMyAdmin).
 *
 * On a cPanel server, replace these values with the cPanel database details.
 * This file is blocked from the web by .htaccess.
 */
return array(
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => 'weblingo',
    'DB_USER' => 'root',
    'DB_PASS' => 'taha1234',
    // Tried when DB_PASS is refused: XAMPP's default empty root password.
    'DB_PASS_FALLBACK' => '',

    // Empty = detected from the address in the browser (e.g. http://localhost/weblingo).
    'APP_URL' => '',

    // Optional shared password for the tool screen. Empty = opens directly.
    'TOOL_PASSWORD' => '',

    // Your LibreTranslate server.
    'LIBRETRANSLATE_URL' => 'http://117.102.7.15:8089',
    'LIBRETRANSLATE_API_KEY' => '',

    'MAX_PAGES_PER_SITE' => 50,
    'LIVE_TRANSLATE' => true,
    'LIVE_TRANSLATE_DAILY_CHARS' => 300000,

    'APP_DEBUG' => false,
);
