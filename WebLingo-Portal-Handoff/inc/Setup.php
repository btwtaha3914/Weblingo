<?php

/**
 * First-run setup: shown only while config.local.php does not exist.
 * Tests the database, creates the tables, checks the translation server and
 * writes config.local.php, so nobody has to edit files on the server.
 */
class Setup
{
    public static function handle($method)
    {
        $values = array(
            'DB_HOST' => 'localhost',
            'DB_PORT' => '3306',
            'DB_NAME' => '',
            'DB_USER' => '',
            'DB_PASS' => '',
            'TOOL_USERNAME' => 'admin',
            'TOOL_PASSWORD' => '',
            'LIBRETRANSLATE_URL' => LIBRETRANSLATE_URL,
            'LIBRETRANSLATE_API_KEY' => '',
            'APP_URL' => ScriptBuilder::toolBase(),
        );
        $errors = array();
        $notes = array();
        $manual = null;

        if ($method === 'POST') {
            if (!verify_csrf()) {
                $errors[] = 'Your session expired. Please submit the form again.';
            }
            foreach ($values as $key => $default) {
                if (isset($_POST[$key])) {
                    $values[$key] = trim((string) $_POST[$key]);
                }
            }
            $values['APP_URL'] = rtrim($values['APP_URL'], '/');
            $values['LIBRETRANSLATE_URL'] = rtrim($values['LIBRETRANSLATE_URL'], '/');
            if ($values['DB_NAME'] === '' || $values['DB_USER'] === '') {
                $errors[] = 'Enter the database name and user.';
            }
            if ($values['TOOL_USERNAME'] === '') {
                $errors[] = 'Choose a login name for the tool.';
            }
            if (strlen($values['TOOL_PASSWORD']) < 8) {
                $errors[] = 'Choose a tool password of at least 8 characters.';
            }
            if ($values['APP_URL'] !== '' && !preg_match('#^https?://[^\s/]+(/[^\s]*)?$#', $values['APP_URL'])) {
                $errors[] = 'The tool address must look like https://translate.yourcompany.com';
            }
            if (!preg_match('#^https?://\S+$#', $values['LIBRETRANSLATE_URL'])) {
                $errors[] = 'The LibreTranslate address must look like http://server:port';
            }

            $pdo = null;
            if (!$errors) {
                try {
                    $pdo = new PDO(
                        'mysql:host=' . $values['DB_HOST'] . ';port=' . (int) $values['DB_PORT'] . ';dbname=' . $values['DB_NAME'] . ';charset=utf8mb4',
                        $values['DB_USER'],
                        $values['DB_PASS'],
                        array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8)
                    );
                    $pdo->exec("SET NAMES utf8mb4, time_zone = '+00:00'");
                    Installer::ensure($pdo);
                    $notes[] = 'Database connected and tables created.';
                } catch (Throwable $e) {
                    $errors[] = 'Could not use the database: ' . $e->getMessage();
                }
            }

            if (!$errors) {
                $check = http_json_request($values['LIBRETRANSLATE_URL'] . '/languages', 'GET');
                if ($check['ok'] && is_array($check['body'])) {
                    $notes[] = 'Translation server reachable (' . count($check['body']) . ' languages).';
                } else {
                    $notes[] = 'Warning: the translation server did not answer (' . ($check['status'] ? 'HTTP ' . $check['status'] : ($check['error'] ?: 'no response')) .
                        '). Setup is saved anyway; ask the host to allow outgoing connections to it.';
                }
                $config = array(
                    'DB_HOST' => $values['DB_HOST'],
                    'DB_PORT' => $values['DB_PORT'],
                    'DB_NAME' => $values['DB_NAME'],
                    'DB_USER' => $values['DB_USER'],
                    'DB_PASS' => $values['DB_PASS'],
                    'APP_URL' => $values['APP_URL'],
                    'TOOL_USERNAME' => $values['TOOL_USERNAME'],
                    'TOOL_PASSWORD' => $values['TOOL_PASSWORD'],
                    'LIBRETRANSLATE_URL' => $values['LIBRETRANSLATE_URL'],
                    'LIBRETRANSLATE_API_KEY' => $values['LIBRETRANSLATE_API_KEY'],
                    'MAX_PAGES_PER_SITE' => 50,
                    'LIVE_TRANSLATE' => true,
                    'LIVE_TRANSLATE_DAILY_CHARS' => 300000,
                    'APP_DEBUG' => false,
                );
                $php = "<?php\n// Written by the WebLingo Setup page on " . gmdate('Y-m-d H:i') . " UTC.\n"
                    . "// Edit with care; delete this file to run Setup again.\nreturn " . var_export($config, true) . ";\n";
                $file = __DIR__ . '/../config.local.php';
                if (@file_put_contents($file, $php, LOCK_EX) === false) {
                    $manual = $php;
                    $notes[] = 'The server did not allow writing config.local.php. Create it next to index.php with the content below, then reload.';
                } else {
                    @chmod($file, 0640);
                    // The password just chosen also unlocks this browser.
                    $_SESSION['tool_unlocked'] = Auth::sessionMark($values['TOOL_USERNAME'], $values['TOOL_PASSWORD']);
                }
            }
        }

        View::render('setup', array(
            'title' => 'Setup · ' . APP_NAME,
            'values' => $values,
            'errors' => $errors,
            'notes' => $notes,
            'manual' => $manual,
            'done' => $method === 'POST' && !$errors,
        ));
    }
}
