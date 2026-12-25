<?php

/**
 * Translates text the widget found on a page that has no translation yet
 * (pages that were not scanned, news added later, content loaded by
 * JavaScript). Translation memory first, then LibreTranslate. Results are
 * saved as approved translations, so later visitors get them from the normal
 * dictionary. A daily character budget per website limits abuse of this
 * public endpoint.
 */
class LiveTranslate
{
    public static function handle($project, $lang, $strings, $pageUrl)
    {
        if (!LIVE_TRANSLATE) {
            return array('dictionary' => (object) array(), 'disabled' => true);
        }
        $lang = strtolower($lang);
        if (!in_array($lang, $project['target_languages'], true)) {
            throw new WidgetHttpError('This language is not enabled for the website.', 400);
        }

        // Normalise and keep only real text (same rules as reported strings).
        $items = array();
        foreach (array_slice((array) $strings, 0, 40) as $string) {
            if (!is_string($string)) {
                continue;
            }
            $string = Segments::normalize($string);
            if ($string === '' || strlen($string) > 2000 || preg_match('/<(?!\/?g\d+>)/', $string) || preg_match('/&(?!amp;|lt;|gt;)/', $string)) {
                continue;
            }
            if (!Segments::isMeaningful(Segments::toPlainText($string))) {
                continue;
            }
            $items[Auth::hashSourceText($string)] = $string;
        }
        if (empty($items)) {
            return array('dictionary' => (object) array());
        }

        // Store the texts (also links them to the page for the tool's Review).
        Repository::storeMissingStrings($project, $pageUrl, array_values($items));
        $hashes = array_keys($items);
        $ph = implode(',', array_fill(0, count($hashes), '?'));
        $rows = Database::all(
            "SELECT s.id, s.content_hash, s.source_text, t.translated_text, t.status
             FROM source_strings s
             LEFT JOIN translations t ON t.string_id = s.id AND t.target_language = ?
             WHERE s.project_id = ? AND s.content_hash IN ($ph)",
            array_merge(array($lang, (int) $project['id']), $hashes)
        );

        $dictionary = array();
        $todo = array();
        foreach ($rows as $row) {
            if ($row['status'] === 'approved' && $row['translated_text'] !== null) {
                $dictionary[$row['content_hash']] = $row['translated_text'];
            } elseif ($row['status'] !== 'approved') {
                $todo[] = $row;
            }
        }
        if (empty($todo)) {
            return array('dictionary' => (object) $dictionary);
        }

        // Translation memory (all websites).
        $memory = TranslationEngine::lookupMemory(null, array_map(function ($r) {
            return $r['source_text'];
        }, $todo), $project['source_language'], $lang);
        $remaining = array();
        foreach ($todo as $row) {
            if (isset($memory[$row['source_text']])) {
                self::save($row['id'], $lang, $memory[$row['source_text']], 'translation-memory');
                $dictionary[$row['content_hash']] = $memory[$row['source_text']];
            } else {
                $remaining[] = $row;
            }
        }
        if (empty($remaining)) {
            return array('dictionary' => (object) $dictionary);
        }

        // Daily budget per website.
        $chars = 0;
        foreach ($remaining as $row) {
            $chars += strlen($row['source_text']);
        }
        $today = gmdate('Y-m-d');
        $used = (int) Database::scalar('SELECT translated_chars FROM usage_statistics WHERE project_id = ? AND date = ?', array((int) $project['id'], $today));
        if ($used + $chars > LIVE_TRANSLATE_DAILY_CHARS) {
            return array('dictionary' => (object) $dictionary, 'limited' => true);
        }

        $results = TranslationEngine::translateSegments(array_map(function ($r) {
            return $r['source_text'];
        }, $remaining), $project['source_language'], $lang);
        $memoryRows = array();
        foreach ($results as $i => $result) {
            if (empty($result['ok'])) {
                continue;
            }
            $row = $remaining[$i];
            self::save($row['id'], $lang, $result['text'], 'libretranslate');
            $dictionary[$row['content_hash']] = $result['text'];
            $memoryRows[] = array('sourceText' => $row['source_text'], 'translatedText' => $result['text']);
        }
        if ($memoryRows) {
            TranslationEngine::saveMemory(null, $memoryRows, $project['source_language'], $lang);
        }
        Database::execute(
            'INSERT INTO usage_statistics (project_id, date, translated_chars, widget_requests, created_at) VALUES (?, ?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE translated_chars = translated_chars + VALUES(translated_chars), widget_requests = widget_requests + 1',
            array((int) $project['id'], $today, $chars)
        );
        return array('dictionary' => (object) $dictionary);
    }

    private static function save($stringId, $lang, $text, $model)
    {
        Database::execute(
            "INSERT INTO translations (string_id, target_language, translated_text, status, model_version, is_reviewed, created_at, updated_at)
             VALUES (?, ?, ?, 'approved', ?, 0, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                translated_text = CASE WHEN is_reviewed = 0 THEN VALUES(translated_text) ELSE translated_text END,
                status = CASE WHEN is_reviewed = 0 THEN 'approved' ELSE status END,
                model_version = CASE WHEN is_reviewed = 0 THEN VALUES(model_version) ELSE model_version END,
                updated_at = NOW()",
            array((int) $stringId, $lang, $text, $model)
        );
    }
}
