<?php
/**
 * Copy this file to config.local.php and fill in your values.
 * config.local.php is ignored by git and blocked from the web by .htaccess.
 */
return array(
    // cPanel > MySQL Databases. On cPanel the names are usually prefixed,
    // e.g. "cpaneluser_weblingo".
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => 'cpaneluser_weblingo',
    'DB_USER' => 'cpaneluser_weblingo',
    'DB_PASS' => 'your-database-password',

    // Public address of this tool, no trailing slash.
    'APP_URL' => 'https://translate.yourcompany.com',

    // Login and password for the sign-in page. Without a password nobody can
    // open the tool. Use at least 8 characters.
    'TOOL_USERNAME' => 'admin',
    'TOOL_PASSWORD' => '',

    // Optional: shown on the website for people who need a login.
    'CONTACT_EMAIL' => '',

    // Your LibreTranslate server.
    'LIBRETRANSLATE_URL' => 'http://117.102.7.15:8089',
    'LIBRETRANSLATE_API_KEY' => '',

    // Max pages scanned per website.
    'MAX_PAGES_PER_SITE' => 50,

    // Text that has no translation yet (pages not scanned, news added later)
    // is translated the first time a visitor views it, then saved.
    'LIVE_TRANSLATE' => true,
    // Safety limit per website per day (characters sent to LibreTranslate).
    'LIVE_TRANSLATE_DAILY_CHARS' => 300000,

    'APP_DEBUG' => false,
);
