<?php

class Pipeline
{
    public static function storeExtraction($projectId, $extraction, $status = 'extracted')
    {
        $urlPath = substr($extraction['finalUrl'] ?: $extraction['url'], 0, 500);
        $title = substr($extraction['title'], 0, 255);
        Database::execute(
            'INSERT INTO pages (project_id, url_path, title, extraction_status, translation_status, string_count, last_extracted_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())
             ON DUPLICATE KEY UPDATE title = VALUES(title), extraction_status = VALUES(extraction_status),
                string_count = VALUES(string_count), last_extracted_at = NOW(), updated_at = NOW()',
            array((int) $projectId, $urlPath, $title, $status, 'untranslated', (int) $extraction['stringCount'])
        );
        $page = Database::one('SELECT * FROM pages WHERE project_id = ? AND url_path = ? LIMIT 1', array((int) $projectId, $urlPath));
        if (!$page) {
            throw new Exception('Could not save the extracted page.');
        }

        $strings = array();
        foreach ($extraction['strings'] as $string) {
            Database::execute(
                'INSERT INTO source_strings (project_id, content_hash, source_text, word_count, context_hint, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE context_hint = VALUES(context_hint)',
                array((int) $projectId, $string['contentHash'], $string['sourceText'], (int) $string['wordCount'], substr($string['contextHint'], 0, 100))
            );
            $strings[$string['contentHash']] = $string;
        }

        Database::execute('DELETE FROM page_strings WHERE page_id = ?', array((int) $page['id']));
        foreach ($strings as $hash => $string) {
            $row = Database::one(
                'SELECT id FROM source_strings WHERE project_id = ? AND content_hash = ? LIMIT 1',
                array((int) $projectId, $hash)
            );
            if (!$row) {
                continue;
            }
            Database::execute(
                'INSERT INTO page_strings (page_id, string_id, dom_selector, occurrence_index, created_at) VALUES (?, ?, ?, ?, NOW())',
                array((int) $page['id'], (int) $row['id'], $string['domSelector'], (int) $string['occurrenceIndex'])
            );
        }

        return array('page' => $page, 'strings' => array_values($strings), 'storedCount' => count($strings));
    }

    private static function pageJoin($job, &$params)
    {
        $project = Repository::project($job['project_id']);
        if (!$project || !Scope::isSection($project)) {
            if (!$job['page_id']) return '';
            $params[] = (int) $job['page_id'];
            return 'INNER JOIN page_strings ps ON ps.string_id = s.id AND ps.page_id = ?';
        }
        // Older scans may already contain pages outside this section.
        foreach (Repository::pages($job['project_id']) as $page) {
            if ((!$job['page_id'] || (int) $job['page_id'] === (int) $page['id'])
                && Scope::hasPage($project, $page)) {
                $params[] = (int) $page['id'];
            }
        }
        if (!$params) return 'INNER JOIN page_strings ps ON 1 = 0';
        $placeholders = implode(',', array_fill(0, count($params), '?'));
        return "INNER JOIN page_strings ps ON ps.string_id = s.id AND ps.page_id IN ($placeholders)";
    }

    public static function countPending($job)
    {
        $params = array();
        $join = self::pageJoin($job, $params);
        // Same order as the placeholders: JOIN (language) before WHERE (project).
        $params[] = $job['target_language'];
        $params[] = (int) $job['project_id'];
        $params[] = $job['created_at'];
        return (int) Database::scalar(
            "SELECT COUNT(DISTINCT s.id) AS n
             FROM source_strings s
             $join
             LEFT JOIN translations t ON t.string_id = s.id AND t.target_language = ?
             WHERE s.project_id = ?
               AND (t.id IS NULL OR (t.status = 'failed' AND t.updated_at < ?))",
            $params
        );
    }

    public static function selectPending($job, $limit = 400)
    {
        $params = array();
        $join = self::pageJoin($job, $params);
        $params[] = $job['target_language'];
        $params[] = (int) $job['project_id'];
        $params[] = $job['created_at'];
        $params[] = max(1, (int) $limit);
        return Database::all(
            "SELECT DISTINCT s.id, s.source_text
             FROM source_strings s
             $join
             LEFT JOIN translations t ON t.string_id = s.id AND t.target_language = ?
             WHERE s.project_id = ?
               AND (t.id IS NULL OR (t.status = 'failed' AND t.updated_at < ?))
             ORDER BY s.id ASC
             LIMIT ?",
            $params
        );
    }

    public static function countFailed($job)
    {
        $params = array();
        $join = self::pageJoin($job, $params);
        $params[] = $job['target_language'];
        $params[] = (int) $job['project_id'];
        $params[] = $job['created_at'];
        return (int) Database::scalar(
            "SELECT COUNT(DISTINCT s.id) AS n
             FROM source_strings s
             $join
             INNER JOIN translations t ON t.string_id = s.id AND t.target_language = ?
             WHERE s.project_id = ? AND t.status = 'failed' AND t.updated_at >= ?",
            $params
        );
    }

    public static function createJob($projectId, $targetLanguage, $pageId = null)
    {
        $project = Repository::project($projectId);
        if (!$project) {
            throw new Exception('Project not found.');
        }
        TranslationEngine::assertPair($project['source_language'], $targetLanguage);
        $now = date('Y-m-d H:i:s');
        $probe = array(
            'project_id' => (int) $projectId,
            'page_id' => $pageId ? (int) $pageId : null,
            'target_language' => strtolower($targetLanguage),
            'created_at' => $now,
        );
        $total = self::countPending($probe);
        $id = Database::insert(
            'INSERT INTO translation_jobs (project_id, page_id, target_language, status, total_strings, completed_strings, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?)',
            array((int) $projectId, $pageId ? (int) $pageId : null, strtolower($targetLanguage), $total === 0 ? 'completed' : 'pending', $total, $now, $now)
        );
        $targets = $project['target_languages'];
        $targetLanguage = strtolower($targetLanguage);
        if (!in_array($targetLanguage, $targets, true)) {
            $targets[] = $targetLanguage;
            Database::execute('UPDATE projects SET target_languages = ?, updated_at = NOW() WHERE id = ?', array(json_encode($targets), (int) $projectId));
        }
        return Database::one('SELECT * FROM translation_jobs WHERE id = ? LIMIT 1', array($id));
    }

    public static function getJob($jobId)
    {
        return Database::one('SELECT * FROM translation_jobs WHERE id = ? LIMIT 1', array((int) $jobId));
    }

    public static function getJobProgress($jobId)
    {
        $job = self::getJob($jobId);
        if (!$job) {
            return null;
        }
        $remaining = in_array($job['status'], array('completed', 'completed_with_errors'), true) ? 0 : self::countPending($job);
        $failed = self::countFailed($job);
        return array(
            'id' => (int) $job['id'],
            'projectId' => (int) $job['project_id'],
            'pageId' => $job['page_id'] !== null ? (int) $job['page_id'] : null,
            'targetLanguage' => $job['target_language'],
            'status' => $job['status'],
            'total' => (int) $job['total_strings'],
            'done' => max(0, (int) $job['total_strings'] - $remaining - $failed),
            'failed' => $failed,
            'remaining' => $remaining,
            'lastError' => $job['error_message'],
        );
    }

    private static function saveTranslations($rows, $targetLanguage)
    {
        foreach ($rows as $row) {
            Database::execute(
                "INSERT INTO translations
                    (string_id, target_language, translated_text, status, model_version, is_reviewed, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 0, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    translated_text = CASE WHEN is_reviewed = 0 THEN VALUES(translated_text) ELSE translated_text END,
                    status = CASE WHEN is_reviewed = 0 THEN VALUES(status) ELSE status END,
                    model_version = CASE WHEN is_reviewed = 0 THEN VALUES(model_version) ELSE model_version END,
                    updated_at = CASE WHEN is_reviewed = 0 THEN NOW() ELSE updated_at END",
                array((int) $row['stringId'], $targetLanguage, $row['text'], $row['status'], $row['model'])
            );
        }
    }

    public static function runJobStep($jobId, $autoApprove = false, $userId = null, $budgetMs = 7000, $batchSize = 6)
    {
        $started = microtime(true);
        $job = self::getJob($jobId);
        if (!$job) {
            throw new Exception('Job not found.');
        }
        $project = Repository::project($job['project_id']);
        if (!$project) {
            throw new Exception('Project not found.');
        }
        $src = $project['source_language'];
        $tgt = $job['target_language'];
        $okStatus = $autoApprove ? 'approved' : 'draft';
        $translated = 0;
        $fromMemory = 0;
        $failedNow = 0;
        $lastError = $job['error_message'];

        if (!in_array($job['status'], array('completed', 'completed_with_errors'), true)) {
            if ($job['status'] === 'pending') {
                Database::execute("UPDATE translation_jobs SET status = 'in_progress', updated_at = NOW() WHERE id = ?", array((int) $jobId));
            }

            $pending = self::selectPending($job, 400);
            if (!empty($pending)) {
                $memory = TranslationEngine::lookupMemory($userId, array_map(function ($p) {
                    return $p['source_text'];
                }, $pending), $src, $tgt);
                $memoryRows = array();
                foreach ($pending as $item) {
                    if (isset($memory[$item['source_text']])) {
                        $memoryRows[] = array('stringId' => (int) $item['id'], 'text' => $memory[$item['source_text']], 'status' => $okStatus, 'model' => 'translation-memory');
                    }
                }
                if (!empty($memoryRows)) {
                    self::saveTranslations($memoryRows, $tgt);
                    $fromMemory = count($memoryRows);
                    $hitIds = array();
                    foreach ($memoryRows as $row) {
                        $hitIds[$row['stringId']] = true;
                    }
                    $pending = array_values(array_filter($pending, function ($item) use ($hitIds) {
                        return !isset($hitIds[(int) $item['id']]);
                    }));
                }
            }

            $remainingMs = $budgetMs - ((microtime(true) - $started) * 1000) - 800;
            $batchSize = max(1, min((int) $batchSize, 40));
            // Translate batch after batch until the time budget for this request is used.
            while (!empty($pending) && $remainingMs > 1500) {
                $batch = array_slice($pending, 0, $batchSize);
                $pending = array_slice($pending, count($batch));
                try {
                    $results = TranslationEngine::translateSegments(array_map(function ($p) {
                        return $p['source_text'];
                    }, $batch), $src, $tgt);
                    $okRows = array();
                    $failRows = array();
                    $memoryEntries = array();
                    foreach ($results as $i => $result) {
                        $item = $batch[$i];
                        if (!empty($result['ok'])) {
                            $okRows[] = array('stringId' => (int) $item['id'], 'text' => $result['text'], 'status' => $okStatus, 'model' => 'libretranslate');
                            $memoryEntries[] = array('sourceText' => $item['source_text'], 'translatedText' => $result['text']);
                        } elseif (empty($result['deferred'])) {
                            $failRows[] = array('stringId' => (int) $item['id'], 'text' => $item['source_text'], 'status' => 'failed', 'model' => 'libretranslate');
                            $lastError = isset($result['error']) ? $result['error'] : 'Translation failed';
                        } elseif (!empty($result['error']) && $result['error'] !== 'not attempted') {
                            $lastError = $result['error'];
                        }
                    }
                    self::saveTranslations($okRows, $tgt);
                    self::saveTranslations($failRows, $tgt);
                    if (!empty($memoryEntries)) {
                        try {
                            TranslationEngine::saveMemory($userId, $memoryEntries, $src, $tgt);
                        } catch (Exception $e) {
                            error_log('[weblingo] memory save failed: ' . $e->getMessage());
                        }
                    }
                    $translated += count($okRows);
                    $failedNow += count($failRows);
                } catch (Exception $e) {
                    $lastError = $e->getMessage();
                    if ($e instanceof TranslationException && !$e->retryable) {
                        Database::execute("UPDATE translation_jobs SET status = 'failed', error_message = ?, updated_at = NOW() WHERE id = ?", array($lastError, (int) $jobId));
                    }
                    break;
                }
                $remainingMs = $budgetMs - ((microtime(true) - $started) * 1000) - 800;
            }

            $remaining = self::countPending($job);
            $failed = self::countFailed($job);
            $finished = $remaining === 0;
            $current = self::getJob($jobId);
            $status = ($current && $current['status'] === 'failed') ? 'failed' : ($finished ? ($failed ? 'completed_with_errors' : 'completed') : 'in_progress');
            Database::execute(
                'UPDATE translation_jobs SET status = ?, completed_strings = ?, error_message = ?, updated_at = NOW() WHERE id = ?',
                array($status, max(0, (int) $job['total_strings'] - $remaining - $failed), $lastError, (int) $jobId)
            );
            if ($finished && $job['page_id']) {
                Database::execute(
                    'UPDATE pages SET translation_status = ?, updated_at = NOW() WHERE id = ?',
                    array($failed ? 'partial' : 'translated', (int) $job['page_id'])
                );
            }
            if ($finished) {
                Repository::audit($userId, (int) $job['project_id'], 'translation_job_completed', array(
                    'jobId' => (int) $jobId,
                    'targetLanguage' => $tgt,
                    'total' => (int) $job['total_strings'],
                    'failed' => $failed,
                ));
            }
        }

        return array(
            'progress' => self::getJobProgress($jobId),
            'translated' => $translated,
            'fromMemory' => $fromMemory,
            'failedNow' => $failedNow,
            'durationMs' => (int) round((microtime(true) - $started) * 1000),
            'batchSize' => $batchSize,
            'nextBatchSize' => $batchSize,
        );
    }

    public static function translatePage($projectId, $url, $targetLanguages = null, $autoApprove = false, $userId = null)
    {
        $project = Repository::accessibleProject($projectId);
        $fetched = Extractor::fetchHtml($url);
        $extraction = Extractor::extract($fetched['html'], $url, $fetched['finalUrl']);
        $stored = self::storeExtraction($project['id'], $extraction);

        if ($targetLanguages === null) {
            $targetLanguages = $project['target_languages'];
        }
        if (is_string($targetLanguages)) {
            $targetLanguages = array($targetLanguages);
        }
        $jobs = array();
        foreach ($targetLanguages as $language) {
            $language = strtolower(trim($language));
            if ($language === '' || $language === $project['source_language']) {
                continue;
            }
            $job = self::createJob($project['id'], $language, $stored['page']['id']);
            $jobs[] = array('id' => (int) $job['id'], 'targetLanguage' => $language, 'total' => (int) $job['total_strings']);
        }
        Repository::audit($userId, (int) $project['id'], 'page_extracted', array(
            'url' => $extraction['finalUrl'],
            'strings' => $extraction['stringCount'],
        ));
        return array('extraction' => $extraction, 'page' => $stored['page'], 'jobs' => $jobs);
    }

    private static function refreshJobStatus($jobId, $userId, $lastError = null)
    {
        $job = self::getJob($jobId);
        if (!$job) {
            return;
        }
        $remaining = self::countPending($job);
        $failed = self::countFailed($job);
        $finished = $remaining === 0;
        $wasFinished = in_array($job['status'], array('completed', 'completed_with_errors'), true);
        $status = $job['status'] === 'failed' ? 'failed' : ($finished ? ($failed ? 'completed_with_errors' : 'completed') : 'in_progress');
        Database::execute(
            'UPDATE translation_jobs SET status = ?, completed_strings = ?, error_message = ?, updated_at = NOW() WHERE id = ?',
            array($status, max(0, (int) $job['total_strings'] - $remaining - $failed), $lastError !== null ? $lastError : $job['error_message'], (int) $jobId)
        );
        if ($finished && !$wasFinished) {
            if ($job['page_id']) {
                Database::execute(
                    'UPDATE pages SET translation_status = ?, updated_at = NOW() WHERE id = ?',
                    array($failed ? 'partial' : 'translated', (int) $job['page_id'])
                );
            }
            Repository::audit($userId, (int) $job['project_id'], 'translation_job_completed', array(
                'jobId' => (int) $jobId,
                'targetLanguage' => $job['target_language'],
                'total' => (int) $job['total_strings'],
                'failed' => $failed,
            ));
        }
    }

    public static function claimForBrowser($jobId, $limit, $excludeIds, $autoApprove, $userId = null)
    {
        $job = self::getJob($jobId);
        if (!$job) {
            throw new Exception('Job not found.');
        }
        $project = Repository::project($job['project_id']);
        if (!$project) {
            throw new Exception('Project not found.');
        }
        $exclude = array();
        foreach ((array) $excludeIds as $id) {
            $exclude[(int) $id] = true;
        }
        $fromMemory = 0;
        $items = array();
        if (!in_array($job['status'], array('completed', 'completed_with_errors', 'failed'), true)) {
            $pending = self::selectPending($job, min(400, (int) $limit + count($exclude) + 100));
            $memory = TranslationEngine::lookupMemory($userId, array_map(function ($p) {
                return $p['source_text'];
            }, $pending), $project['source_language'], $job['target_language']);
            $hitRows = array();
            foreach ($pending as $item) {
                if (isset($memory[$item['source_text']])) {
                    $hitRows[] = array(
                        'stringId' => (int) $item['id'],
                        'text' => $memory[$item['source_text']],
                        'status' => $autoApprove ? 'approved' : 'draft',
                        'model' => 'translation-memory',
                    );
                }
            }
            if (!empty($hitRows)) {
                self::saveTranslations($hitRows, $job['target_language']);
                $fromMemory = count($hitRows);
                self::refreshJobStatus($jobId, $userId, null);
            }
            foreach ($pending as $item) {
                if (isset($memory[$item['source_text']]) || isset($exclude[(int) $item['id']])) {
                    continue;
                }
                $items[] = array('stringId' => (int) $item['id'], 'sourceText' => $item['source_text']);
                if (count($items) >= (int) $limit) {
                    break;
                }
            }
        }
        return array(
            'sourceLanguage' => $project['source_language'],
            'targetLanguage' => $job['target_language'],
            'fromMemory' => $fromMemory,
            'items' => $items,
            'progress' => self::getJobProgress($jobId),
        );
    }

    public static function saveBrowserResults($jobId, $results, $autoApprove, $userId = null, $engine = 'chrome-on-device')
    {
        $job = self::getJob($jobId);
        if (!$job) {
            throw new Exception('Job not found.');
        }
        $project = Repository::project($job['project_id']);
        if (!$project) {
            throw new Exception('Project not found.');
        }
        $ids = array();
        foreach ((array) $results as $result) {
            if (isset($result['stringId']) && (int) $result['stringId'] > 0) {
                $ids[] = (int) $result['stringId'];
            }
        }
        if (empty($ids)) {
            return array('accepted' => 0, 'rejected' => array(), 'progress' => self::getJobProgress($jobId));
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::all(
            "SELECT id, source_text FROM source_strings WHERE project_id = ? AND id IN ($placeholders)",
            array_merge(array((int) $job['project_id']), $ids)
        );
        $sources = array();
        foreach ($rows as $row) {
            $sources[(int) $row['id']] = $row['source_text'];
        }
        $ok = array();
        $memoryRows = array();
        $rejected = array();
        foreach ($results as $result) {
            $stringId = isset($result['stringId']) ? (int) $result['stringId'] : 0;
            $source = isset($sources[$stringId]) ? $sources[$stringId] : null;
            $raw = isset($result['text']) && is_string($result['text']) ? trim($result['text']) : '';
            if (!$source || $raw === '' || strlen($raw) > 20000) {
                $rejected[] = $stringId;
                continue;
            }
            if (Segments::hasPlaceholders($source)) {
                if (!Segments::placeholdersMatch($source, $raw)) {
                    $rejected[] = $stringId;
                    continue;
                }
                $skeleton = $raw;
            } else {
                if (preg_match('/<\/?[a-z][^>]*>/i', $raw)) {
                    $rejected[] = $stringId;
                    continue;
                }
                $skeleton = Segments::escapeText($raw);
            }
            $ok[] = array(
                'stringId' => $stringId,
                'text' => $skeleton,
                'status' => $autoApprove ? 'approved' : 'draft',
                'model' => $engine,
            );
            $memoryRows[] = array('sourceText' => $source, 'translatedText' => $skeleton);
        }
        self::saveTranslations($ok, $job['target_language']);
        if (!empty($memoryRows)) {
            try {
                TranslationEngine::saveMemory($userId, $memoryRows, $project['source_language'], $job['target_language']);
            } catch (Exception $e) {
                error_log('[weblingo] memory save failed: ' . $e->getMessage());
            }
        }
        self::refreshJobStatus($jobId, $userId, null);
        return array('accepted' => count($ok), 'rejected' => $rejected, 'progress' => self::getJobProgress($jobId));
    }

    public static function pageStrings($pageId, $targetLanguage, $limit = 1000)
    {
        return Database::all(
            "SELECT s.id AS stringId, s.source_text AS sourceText, s.context_hint AS contextHint,
                    t.translated_text AS translatedText, t.status AS status
             FROM page_strings ps
             INNER JOIN source_strings s ON s.id = ps.string_id
             LEFT JOIN translations t ON t.string_id = s.id AND t.target_language = ?
             WHERE ps.page_id = ?
             ORDER BY ps.occurrence_index ASC, ps.id ASC
             LIMIT ?",
            array($targetLanguage, (int) $pageId, (int) $limit)
        );
    }
}
