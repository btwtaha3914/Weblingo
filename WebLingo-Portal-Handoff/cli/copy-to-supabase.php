<?php
/**
 * Copies all websites and translations from this computer's MySQL (settings in
 * config.local.php) to the empty PostgreSQL database in DATABASE_URL.
 * MySQL is only read. Normally started by cli/setup-supabase.ps1.
 */
if (PHP_SAPI !== 'cli') exit(1);
define('WEBLINGO_LOADED', true);
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/PostgresSql.php';
require __DIR__ . '/../inc/Database.php';
require __DIR__ . '/../inc/Installer.php';

try {
    if (!Database::isPostgres()) throw new Exception('DATABASE_URL is not set.');
    $to = Database::pdo();
    if ($to->query("SELECT current_setting('TimeZone')")->fetchColumn() !== 'UTC') {
        echo "Note: the database does not use UTC.\n";
    }
    Installer::ensure();
    if ((int) $to->query('SELECT COUNT(*) FROM projects')->fetchColumn() > 0) {
        echo "This database already has websites, so nothing was copied.\n";
        exit(0);
    }

    $from = null;
    foreach (array_unique(array(DB_PASS, (string) cfg('DB_PASS_FALLBACK', DB_PASS))) as $password) {
        try {
            $from = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, $password, array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
            ));
            break;
        } catch (PDOException $e) {
            $error = $e;
        }
    }
    if (!$from) throw $error;

    // Parents before children.
    $tables = array('users', 'projects', 'project_domains', 'supported_languages', 'pages', 'source_strings', 'page_strings',
        'translations', 'translation_jobs', 'glossary_entries', 'installation_tokens', 'audit_events', 'usage_statistics',
        'user_translation_memory', 'shared_translation_memory', 'script_builds', 'site_images', 'image_overrides');
    $to->beginTransaction();
    foreach ($tables as $table) {
        $count = 0;
        $last = 0;
        do {
            $rows = $from->query("SELECT * FROM `$table` WHERE id > $last ORDER BY id LIMIT " . ($table === 'script_builds' ? 5 : 1000))->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) break;
            $columns = array_keys($rows[0]);
            $one = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
            $values = array();
            foreach ($rows as $row) {
                foreach ($row as $v) $values[] = is_string($v) ? str_replace("\0", '', $v) : $v;
            }
            $to->prepare("INSERT INTO $table (" . implode(',', $columns) . ') VALUES ' . implode(',', array_fill(0, count($rows), $one)))->execute($values);
            $count += count($rows);
            $last = (int) end($rows)['id'];
        } while (true);
        $to->exec("SELECT setval(pg_get_serial_sequence('$table', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM $table), 1))");
        $source = (int) $from->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        $copied = (int) $to->query("SELECT COUNT(*) FROM $table")->fetchColumn();
        if ($copied !== $source) throw new Exception("$table: $copied of $source rows copied.");
        if ($count) echo str_pad($table, 28) . $count . "\n";
    }
    $to->commit();
    echo "All websites are copied.\n";
} catch (Throwable $e) {
    if (isset($to) && $to->inTransaction()) $to->rollBack();
    // Error texts can contain the address, never print the password.
    fwrite(STDERR, 'Copy failed, nothing was changed: ' . str_replace(DATABASE_URL, '(address)', $e->getMessage()) . "\n");
    exit(1);
}
