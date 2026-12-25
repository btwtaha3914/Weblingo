<?php

class TranslationException extends Exception
{
    public $retryable;

    public function __construct($message, $retryable = false)
    {
        parent::__construct($message);
        $this->retryable = (bool) $retryable;
    }
}

class TranslationEngine
{
    private static $languageCache = null;
    private static $languageCacheAt = 0;
    private static $cacheSeconds = 600;

    public static function configured()
    {
        return LIBRETRANSLATE_URL !== '';
    }

    public static function isRtl($code)
    {
        return Languages::isRtl($code);
    }

    public static function languages($force = false)
    {
        if (!self::configured()) {
            throw new TranslationException('LIBRETRANSLATE_URL is not configured.', false);
        }
        if (!$force && self::$languageCache !== null && (time() - self::$languageCacheAt) < self::$cacheSeconds) {
            return self::$languageCache;
        }
        $response = http_json_request(LIBRETRANSLATE_URL . '/languages', 'GET');
        if (!$response['ok'] || !is_array($response['body'])) {
            throw new TranslationException(
                'LibreTranslate /languages returned ' . ($response['status'] ? 'HTTP ' . $response['status'] : ($response['error'] ?: 'an invalid response')),
                true
            );
        }
        self::$languageCache = $response['body'];
        self::$languageCacheAt = time();
        return self::$languageCache;
    }

    public static function assertPair($source, $target)
    {
        $languages = self::languages();
        $targetCode = Languages::toEngineCode($target);
        $sourceCode = $source === 'auto' ? null : Languages::toEngineCode($source);
        $known = array();
        foreach ($languages as $language) {
            if (isset($language['code'])) {
                $known[$language['code']] = $language;
            }
        }
        if (!isset($known[$targetCode])) {
            throw new TranslationException("Target language '{$target}' is not installed on the LibreTranslate server.", false);
        }
        if ($sourceCode !== null) {
            if (!isset($known[$sourceCode])) {
                throw new TranslationException("Source language '{$source}' is not installed on the LibreTranslate server.", false);
            }
            if (isset($known[$sourceCode]['targets']) && is_array($known[$sourceCode]['targets']) && !in_array($targetCode, $known[$sourceCode]['targets'], true)) {
                throw new TranslationException("LibreTranslate cannot translate {$source} -> {$target}.", false);
            }
        }
    }

    public static function health()
    {
        if (!self::configured()) {
            return array(
                'online' => false,
                'configured' => false,
                'status' => 'not_configured',
                'latency_ms' => null,
                'languages' => 0,
                'error' => 'LIBRETRANSLATE_URL is not set',
            );
        }
        $started = microtime(true);
        try {
            $languages = self::languages(true);
            return array(
                'online' => true,
                'configured' => true,
                'status' => 'healthy',
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'languages' => count($languages),
                'error' => null,
            );
        } catch (Exception $e) {
            return array(
                'online' => false,
                'configured' => true,
                'status' => 'unreachable',
                'latency_ms' => null,
                'languages' => 0,
                'error' => $e->getMessage(),
            );
        }
    }

    public static function call($texts, $source, $target, $format = 'text')
    {
        if (!self::configured()) {
            throw new TranslationException('LIBRETRANSLATE_URL is not configured.', false);
        }
        $body = array(
            'q' => array_values($texts),
            'source' => $source === 'auto' ? 'auto' : Languages::toEngineCode($source),
            'target' => Languages::toEngineCode($target),
            'format' => $format === 'html' ? 'html' : 'text',
        );
        if (LIBRETRANSLATE_API_KEY !== '') {
            $body['api_key'] = LIBRETRANSLATE_API_KEY;
        }

        $lastError = null;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $response = http_json_request(LIBRETRANSLATE_URL . '/translate', 'POST', $body);
            $status = (int) $response['status'];
            if ($response['ok']) {
                $translated = isset($response['body']['translatedText']) ? $response['body']['translatedText'] : null;
                if (!is_array($translated) || count($translated) !== count($body['q'])) {
                    throw new TranslationException('LibreTranslate returned a malformed batch response.', true);
                }
                return array_map(function ($value) {
                    return is_string($value) ? $value : '';
                }, $translated);
            }

            $detail = '';
            if (is_array($response['body']) && !empty($response['body']['error'])) {
                $detail = ': ' . $response['body']['error'];
            } elseif ($response['error']) {
                $detail = ': ' . $response['error'];
            }
            $lastError = new TranslationException(
                'LibreTranslate returned ' . ($status ? 'HTTP ' . $status : 'a connection error') . $detail,
                $status === 429 || $status >= 500 || $status === 0
            );
            if (!$lastError->retryable) {
                throw $lastError;
            }
            if ($attempt < 2) {
                usleep(400000 * (1 << $attempt));
            }
        }
        throw $lastError ?: new TranslationException('LibreTranslate request failed.', true);
    }

    private static function splitIntoBatches($items, $maxItems = 25, $maxChars = 2500)
    {
        $batches = array();
        $current = array();
        $chars = 0;
        foreach ($items as $item) {
            $length = strlen($item['q']);
            if (!empty($current) && (count($current) >= $maxItems || $chars + $length > $maxChars)) {
                $batches[] = $current;
                $current = array();
                $chars = 0;
            }
            $current[] = $item;
            $chars += $length;
        }
        if (!empty($current)) {
            $batches[] = $current;
        }
        return $batches;
    }

    public static function translateBatch($params)
    {
        $started = microtime(true);
        $sourceLang = strtolower(trim(isset($params['source_lang']) ? $params['source_lang'] : 'en'));
        $targetLang = strtolower(trim(isset($params['target_lang']) ? $params['target_lang'] : 'es'));
        $texts = isset($params['texts']) && is_array($params['texts']) ? $params['texts'] : array();
        $userId = isset($params['user_id']) ? (int) $params['user_id'] : null;
        $saveShared = !isset($params['save_to_shared']) || $params['save_to_shared'] !== false;

        $results = array();
        foreach ($texts as $text) {
            $results[] = array('original' => $text, 'translated' => $text, 'cached' => false, 'ok' => false, 'error' => 'not attempted');
        }

        if ($sourceLang === $targetLang) {
            foreach ($results as $i => $unused) {
                $results[$i]['ok'] = true;
                $results[$i]['cached'] = true;
                unset($results[$i]['error']);
            }
        } else {
            self::assertPair($sourceLang, $targetLang);

            $memoryTexts = array();
            foreach ($texts as $text) {
                if (trim($text) !== '') {
                    $memoryTexts[] = trim($text);
                }
            }
            $memory = $sourceLang === 'auto' ? array() : self::lookupMemory($userId, $memoryTexts, $sourceLang, $targetLang);

            $plan = array();
            $unique = array();
            foreach ($texts as $text) {
                $trimmed = trim($text);
                if ($trimmed === '') {
                    $plan[] = array('chunks' => array(), 'memory' => '');
                } elseif (isset($memory[$trimmed])) {
                    $plan[] = array('chunks' => array(), 'memory' => $memory[$trimmed]);
                } else {
                    $chunks = Segments::splitLongText($trimmed);
                    $plan[] = array('chunks' => $chunks, 'memory' => '');
                    foreach ($chunks as $chunk) {
                        if (trim($chunk) !== '' && !preg_match('/^\n+$/', $chunk)) {
                            $unique[$chunk] = true;
                        }
                    }
                }
            }

            $items = array();
            foreach (array_keys($unique) as $index => $chunk) {
                $items[] = array('index' => $index, 'q' => $chunk);
            }
            $translatedChunks = array();
            $firstError = null;
            foreach (self::splitIntoBatches($items) as $batch) {
                try {
                    $out = self::call(array_map(function ($item) {
                        return trim($item['q']);
                    }, $batch), $sourceLang, $targetLang, 'text');
                    foreach ($batch as $i => $item) {
                        $value = isset($out[$i]) ? trim($out[$i]) : '';
                        if ($value !== '') {
                            $translatedChunks[$item['q']] = $value;
                        }
                    }
                } catch (Exception $e) {
                    $firstError = $e->getMessage();
                    if ($e instanceof TranslationException && !$e->retryable) {
                        break;
                    }
                }
            }

            $toRemember = array();
            foreach ($plan as $i => $item) {
                $original = $texts[$i];
                if (trim($original) === '') {
                    $results[$i]['ok'] = true;
                    unset($results[$i]['error']);
                } elseif ($item['memory'] !== '') {
                    $results[$i]['translated'] = $item['memory'];
                    $results[$i]['cached'] = true;
                    $results[$i]['ok'] = true;
                    unset($results[$i]['error']);
                } else {
                    $missing = false;
                    foreach ($item['chunks'] as $chunk) {
                        if (trim($chunk) !== '' && !preg_match('/^\n+$/', $chunk) && !isset($translatedChunks[$chunk])) {
                            $missing = true;
                            break;
                        }
                    }
                    if ($missing) {
                        $results[$i]['translated'] = $original;
                        $results[$i]['ok'] = false;
                        $results[$i]['error'] = $firstError ?: 'Translation failed';
                    } else {
                        $pieces = array();
                        foreach ($item['chunks'] as $chunk) {
                            $pieces[] = preg_match('/^\n+$/', $chunk) ? $chunk : (isset($translatedChunks[$chunk]) ? $translatedChunks[$chunk] : $chunk);
                        }
                        $joined = preg_replace('/ ?(\n+) ?/', '$1', implode(' ', $pieces));
                        $joined = trim($joined);
                        $results[$i]['translated'] = $joined;
                        $results[$i]['ok'] = true;
                        unset($results[$i]['error']);
                        if ($sourceLang !== 'auto') {
                            $toRemember[] = array('sourceText' => trim($original), 'translatedText' => $joined);
                        }
                    }
                }
            }

            if ($saveShared) {
                try {
                    self::saveMemory($userId, $toRemember, $sourceLang, $targetLang);
                } catch (Exception $e) {
                    error_log('[weblingo] failed to save translation memory: ' . $e->getMessage());
                }
            }
        }

        $failed = 0;
        foreach ($results as $result) {
            if (!$result['ok']) {
                $failed++;
            }
        }

        return array(
            'source_lang' => $sourceLang,
            'target_lang' => $targetLang,
            'target_rtl' => self::isRtl($targetLang),
            'count' => count($results),
            'failed_count' => $failed,
            'translations' => $results,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'provider' => 'libretranslate',
            'model_version' => 'libretranslate',
        );
    }

    public static function translateSegments($skeletons, $source, $target)
    {
        $results = array();
        foreach ($skeletons as $skeleton) {
            $results[] = array('ok' => false, 'deferred' => true, 'error' => 'not attempted');
        }

        $plain = array();
        $tagged = array();
        // LibreTranslate's models turn " & " into a stray quote ("Blog & Insights"
        // → 'Blog " Insights'); "and" translates correctly and means the same.
        $fixAmp = strtolower((string) $source) === 'en';
        foreach ($skeletons as $index => $skeleton) {
            if ($fixAmp) {
                $skeleton = preg_replace('/\s&amp;\s/', ' and ', $skeleton);
            }
            if (Segments::hasPlaceholders($skeleton)) {
                $tagged[] = array('index' => $index, 'q' => $skeleton);
            } else {
                $plain[] = array('index' => $index, 'q' => Segments::unescapeText($skeleton));
            }
        }

        $queue = array();
        foreach (self::splitIntoBatches($plain) as $batch) {
            $queue[] = array('batch' => $batch, 'format' => 'text');
        }
        foreach (self::splitIntoBatches($tagged) as $batch) {
            $queue[] = array('batch' => $batch, 'format' => 'html');
        }

        foreach ($queue as $job) {
            try {
                $out = self::call(array_map(function ($item) {
                    return $item['q'];
                }, $job['batch']), $source, $target, $job['format']);
                foreach ($job['batch'] as $i => $item) {
                    $raw = isset($out[$i]) ? trim($out[$i]) : '';
                    if ($raw === '') {
                        $results[$item['index']] = array('ok' => false, 'deferred' => false, 'error' => 'LibreTranslate returned an empty translation');
                    } elseif ($job['format'] === 'html' && !Segments::placeholdersMatch($item['q'], $raw)) {
                        $results[$item['index']] = array('ok' => false, 'deferred' => false, 'error' => 'Translation lost inline markup (links/formatting)');
                    } elseif ($job['format'] === 'html') {
                        $results[$item['index']] = array('ok' => true, 'text' => $raw);
                    } else {
                        $results[$item['index']] = array('ok' => true, 'text' => Segments::escapeText($raw));
                    }
                }
            } catch (Exception $e) {
                foreach ($job['batch'] as $item) {
                    $results[$item['index']] = array('ok' => false, 'deferred' => $e instanceof TranslationException && $e->retryable, 'error' => $e->getMessage());
                }
            }
        }
        return $results;
    }

    public static function lookupMemory($userId, $sourceTexts, $source, $target)
    {
        $found = array();
        if (empty($sourceTexts)) {
            return $found;
        }
        $byHash = array();
        foreach ($sourceTexts as $text) {
            $byHash[Auth::hashSourceText($text)] = $text;
        }
        $hashes = array_keys($byHash);
        foreach (array_chunk($hashes, 500) as $slice) {
            $placeholders = implode(',', array_fill(0, count($slice), '?'));
            $params = array_merge($slice, array($source, $target));
            $shared = Database::all(
                "SELECT source_hash, translated_text FROM shared_translation_memory WHERE source_hash IN ($placeholders) AND source_lang = ? AND target_lang = ?",
                $params
            );
            foreach ($shared as $row) {
                $text = $row['translated_text'];
                if (!self::isLegacyFallback($text) && isset($byHash[$row['source_hash']])) {
                    $found[$byHash[$row['source_hash']]] = $text;
                }
            }
            if ($userId) {
                $own = Database::all(
                    "SELECT source_hash, translated_text FROM user_translation_memory WHERE user_id = ? AND source_hash IN ($placeholders) AND source_lang = ? AND target_lang = ?",
                    array_merge(array((int) $userId), $slice, array($source, $target))
                );
                foreach ($own as $row) {
                    $text = $row['translated_text'];
                    if (!self::isLegacyFallback($text) && isset($byHash[$row['source_hash']])) {
                        $found[$byHash[$row['source_hash']]] = $text;
                    }
                }
            }
        }
        return $found;
    }

    private static function isLegacyFallback($text)
    {
        return preg_match('/^\[[A-Z]{2,3}(-[A-Z]+)?(\]|:)/', (string) $text) === 1;
    }

    public static function saveMemory($userId, $entries, $source, $target)
    {
        if (empty($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            $hash = Auth::hashSourceText($entry['sourceText']);
            Database::execute(
                'INSERT INTO shared_translation_memory (source_hash, source_lang, target_lang, source_text, translated_text, created_at) VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE translated_text = VALUES(translated_text)',
                array($hash, $source, $target, $entry['sourceText'], $entry['translatedText'])
            );
            if ($userId) {
                Database::execute(
                    'INSERT INTO user_translation_memory (user_id, source_hash, source_lang, target_lang, source_text, translated_text, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE translated_text = VALUES(translated_text)',
                    array((int) $userId, $hash, $source, $target, $entry['sourceText'], $entry['translatedText'])
                );
            }
        }
    }
}
