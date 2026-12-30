<?php

/**
 * Creates missing tables/columns on first use, so a fresh cPanel database
 * works without importing anything by hand. Safe to run repeatedly.
 */
class Installer
{
    public static function ensure($pdo = null)
    {
        static $done = false;
        if ($done && $pdo === null) {
            return;
        }
        $done = true;
        $pdo = $pdo ?: Database::pdo();
        if (Database::isPostgres()) {
            // tool_sessions is the last table in the file.
            if ($pdo->query("SELECT to_regclass('tool_sessions')")->fetchColumn() === null) {
                $pdo->exec(file_get_contents(__DIR__ . '/../sql/schema-postgres.sql'));
            }
            return;
        }
        $hasProjects = (bool) $pdo->query("SHOW TABLES LIKE 'projects'")->fetchColumn();
        $hasBuilds = (bool) $pdo->query("SHOW TABLES LIKE 'script_builds'")->fetchColumn();
        $hasImages = (bool) $pdo->query("SHOW TABLES LIKE 'image_overrides'")->fetchColumn();
        if (!$hasProjects || !$hasBuilds || !$hasImages) {
            self::runSchema($pdo);
        }
        $column = $pdo->query("SHOW COLUMNS FROM `projects` LIKE 'widget_settings'")->fetchColumn();
        if (!$column) {
            $pdo->exec('ALTER TABLE `projects` ADD COLUMN `widget_settings` JSON NULL DEFAULT NULL AFTER `api_key`');
        }
        if (!$pdo->query("SHOW COLUMNS FROM `projects` LIKE 'detected'")->fetchColumn()) {
            $pdo->exec('ALTER TABLE `projects` ADD COLUMN `detected` JSON NULL DEFAULT NULL AFTER `widget_settings`');
        }
    }

    private static function runSchema($pdo)
    {
        $sql = file_get_contents(__DIR__ . '/../sql/schema.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
    }
}
