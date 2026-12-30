<?php

/**
 * The app's queries are written for MySQL. With DATABASE_URL set (Supabase or
 * another PostgreSQL server) each query passes through here first.
 */
class PostgresSql
{
    /** The unique columns that decide whether a row already exists. */
    private static $keys = array(
        'project_domains' => 'project_id, domain',
        'pages' => 'project_id, url_path',
        'source_strings' => 'project_id, content_hash',
        'translations' => 'string_id, target_language',
        'glossary_entries' => 'project_id, source_term, target_language',
        'usage_statistics' => 'project_id, date',
        'user_translation_memory' => 'user_id, source_hash, source_lang, target_lang',
        'shared_translation_memory' => 'source_hash, source_lang, target_lang',
        'site_images' => 'project_id, url_hash',
        'image_overrides' => 'image_id, target_language',
        'tool_sessions' => 'id',
    );

    private static $cache = array();

    public static function translate($sql)
    {
        if (!isset(self::$cache[$sql])) {
            self::$cache[$sql] = self::rewrite($sql);
        }
        return self::$cache[$sql];
    }

    private static function rewrite($sql)
    {
        if (preg_match('/^\s*INSERT INTO (\w+)\s*\(([^)]+)\)(.*?)\s+ON DUPLICATE KEY UPDATE\s+(.*)$/is', $sql, $m)) {
            list(, $table, $columns, $values, $updates) = $m;
            if (!isset(self::$keys[$table])) {
                throw new LogicException('No unique key listed for ' . $table);
            }
            $sql = "INSERT INTO $table ($columns)$values ON CONFLICT (" . self::$keys[$table] . ') DO UPDATE SET '
                . self::updates($updates, $table, array_map('trim', explode(',', $columns)));
        }
        // PostgreSQL lowercases names that are not quoted; the app reads stringId etc.
        $sql = preg_replace('/\bAS ([a-z]+[A-Z]\w*)/', 'AS "$1"', $sql);
        $sql = preg_replace('/CAST\(UNIX_TIMESTAMP\((MAX\([\w.]+\))\) AS CHAR\)/i', 'CAST(CAST(EXTRACT(EPOCH FROM $1) AS BIGINT) AS TEXT)', $sql);
        // Whole seconds, as in MySQL.
        return preg_replace('/\bNOW\(\)/i', "date_trunc('second', now())", $sql);
    }

    private static function updates($updates, $table, $columns)
    {
        $known = implode('|', array_map('preg_quote', $columns));
        $out = array();
        // Split at commas that are not inside brackets.
        foreach (preg_split('/,(?![^()]*\))/', $updates) as $update) {
            list($column, $value) = array_map('trim', explode('=', $update, 2));
            // A plain column name means the row that is already there.
            $value = preg_replace('/(?<![\w.\'(])(' . $known . ')\b(?![\'(])/i', $table . '.$1', $value);
            $value = preg_replace('/\bVALUES\((\w+)\)/i', 'EXCLUDED.$1', $value);
            $out[] = $column . ' = ' . $value;
        }
        return implode(', ', $out);
    }
}
