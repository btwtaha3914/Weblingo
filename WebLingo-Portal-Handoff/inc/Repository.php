<?php

class Repository
{
    public static function normalizeProject($project)
    {
        if (!$project) {
            return null;
        }
        if (isset($project['target_languages']) && is_string($project['target_languages'])) {
            $decoded = json_decode($project['target_languages'], true);
            $project['target_languages'] = is_array($decoded) ? array_values($decoded) : array();
        }
        if (!isset($project['target_languages']) || !is_array($project['target_languages'])) {
            $project['target_languages'] = array();
        }
        $project['is_auto_publish'] = !empty($project['is_auto_publish']);
        return $project;
    }

    public static function normalizeProjects($projects)
    {
        return array_map(array('Repository', 'normalizeProject'), $projects);
    }

    public static function allProjects()
    {
        return self::normalizeProjects(Database::all('SELECT * FROM projects ORDER BY created_at DESC, id DESC'));
    }

    public static function project($id)
    {
        return self::normalizeProject(Database::one('SELECT * FROM projects WHERE id = ? LIMIT 1', array((int) $id)));
    }

    public static function projectByKey($key)
    {
        return self::normalizeProject(Database::one('SELECT * FROM projects WHERE api_key = ? LIMIT 1', array($key)));
    }

    public static function ownerId()
    {
        $userId = Auth::id();
        if ($userId) {
            return $userId;
        }
        $first = Database::one('SELECT id FROM users ORDER BY id ASC LIMIT 1');
        if ($first) {
            return (int) $first['id'];
        }
        $email = 'system@weblingo.local';
        $password = bin2hex(random_bytes(24));
        $id = Database::insert(
            'INSERT INTO users (email, password_hash, full_name, role, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())',
            array($email, Auth::hashPassword($password), 'WebLingo Owner', 'owner')
        );
        return (int) $id;
    }

    public static function accessibleProject($id)
    {
        $project = self::project($id);
        if (!$project) {
            throw new Exception('Project not found.');
        }
        if (REQUIRE_AUTH) {
            $userId = Auth::id();
            if (!$userId) {
                throw new Exception('Please sign in.');
            }
            if ((int) $project['user_id'] !== (int) $userId) {
                throw new Exception('You do not have access to this project.');
            }
        }
        return $project;
    }

    public static function dashboardOverview()
    {
        $totalProjects = (int) Database::scalar('SELECT COUNT(*) FROM projects');
        $totalPages = (int) Database::scalar('SELECT COUNT(*) FROM pages');
        $totalStrings = (int) Database::scalar('SELECT COUNT(*) FROM source_strings');
        $approved = (int) Database::scalar("SELECT COUNT(*) FROM translations WHERE status = 'approved'");
        $draft = (int) Database::scalar("SELECT COUNT(*) FROM translations WHERE status = 'draft'");
        $estimated = max($totalStrings * 3, 1);
        $progress = min(100, (int) round((($approved + $draft * 0.5) / $estimated) * 100));

        return array(
            'totalProjects' => $totalProjects,
            'totalPages' => $totalPages,
            'totalStrings' => $totalStrings,
            'approvedTranslations' => $approved,
            'draftTranslations' => $draft,
            'untranslatedStrings' => max(0, $totalStrings * 3 - ($approved + $draft)),
            'progressPercent' => $progress,
            'languages' => Database::all('SELECT * FROM supported_languages ORDER BY name ASC'),
            'recentProjects' => self::normalizeProjects(Database::all('SELECT * FROM projects ORDER BY created_at DESC, id DESC LIMIT 5')),
            'recentAudits' => Database::all('SELECT * FROM audit_events ORDER BY created_at DESC, id DESC LIMIT 8'),
        );
    }

    public static function projectStats($projectId)
    {
        $pagesCount = (int) Database::scalar('SELECT COUNT(*) FROM pages WHERE project_id = ?', array((int) $projectId));
        $stringsCount = (int) Database::scalar('SELECT COUNT(*) FROM source_strings WHERE project_id = ?', array((int) $projectId));
        $translationsCount = (int) Database::scalar(
            'SELECT COUNT(*) FROM translations t INNER JOIN source_strings s ON s.id = t.string_id WHERE s.project_id = ?',
            array((int) $projectId)
        );
        $approvedCount = (int) Database::scalar(
            "SELECT COUNT(*) FROM translations t INNER JOIN source_strings s ON s.id = t.string_id WHERE s.project_id = ? AND t.status = 'approved'",
            array((int) $projectId)
        );
        return array(
            'pagesCount' => $pagesCount,
            'stringsCount' => $stringsCount,
            'translationsCount' => $translationsCount,
            'approvedCount' => $approvedCount,
        );
    }

    public static function projectList()
    {
        $projects = self::allProjects();
        foreach ($projects as $index => $project) {
            $stats = self::projectStats($project['id']);
            $projects[$index] = array_merge($project, $stats);
        }
        return $projects;
    }

    /** Website summary for the tool: counts per language. */
    public static function siteSummary($project)
    {
        $id = (int) $project['id'];
        // After "only this link" was chosen, public pages of an earlier scan do not count.
        $pageIds = Scope::pageIds($project);
        $only = $pageIds === null ? '' : ' AND s.id IN (SELECT string_id FROM page_strings WHERE page_id IN (' . implode(',', $pageIds ?: array(0)) . '))';
        $strings = (int) Database::scalar('SELECT COUNT(*) FROM source_strings s WHERE s.project_id = ?' . $only, array($id));
        $rows = Database::all(
            "SELECT t.target_language AS lang,
                    SUM(CASE WHEN t.status = 'approved' THEN 1 ELSE 0 END) AS approved,
                    SUM(CASE WHEN t.status = 'draft' THEN 1 ELSE 0 END) AS draft,
                    SUM(CASE WHEN t.status = 'failed' THEN 1 ELSE 0 END) AS failed
             FROM translations t INNER JOIN source_strings s ON s.id = t.string_id
             WHERE s.project_id = ?$only GROUP BY t.target_language",
            array($id)
        );
        $byLang = array();
        foreach ($rows as $row) {
            $byLang[$row['lang']] = $row;
        }
        $languages = array();
        foreach ($project['target_languages'] as $code) {
            $info = Languages::info($code);
            $r = isset($byLang[$code]) ? $byLang[$code] : array('approved' => 0, 'draft' => 0, 'failed' => 0);
            $languages[] = array(
                'code' => $code,
                'name' => $info['name'],
                'nativeName' => $info['nativeName'],
                'rtl' => $info['rtl'],
                'flag' => Languages::flagUrl($code),
                'approved' => (int) $r['approved'],
                'draft' => (int) $r['draft'],
                'failed' => (int) $r['failed'],
                'percent' => $strings > 0 ? min(100, (int) floor(((int) $r['approved'] / $strings) * 100)) : 0,
            );
        }
        return array(
            'id' => $id,
            'name' => $project['name'],
            'url' => $project['base_url'],
            'key' => $project['api_key'],
            'sourceLanguage' => $project['source_language'],
            'languages' => $languages,
            'pages' => $pageIds === null ? (int) Database::scalar('SELECT COUNT(*) FROM pages WHERE project_id = ?', array($id)) : count($pageIds),
            'scope' => Scope::summary($project),
            'fileName' => ScriptBuilder::fileName($project),
            'strings' => $strings,
            'settings' => ScriptBuilder::settingsFor($project),
            'detected' => isset($project['detected']) && $project['detected'] ? json_decode($project['detected'], true) : null,
            'images' => array(
                'total' => (int) Database::scalar('SELECT COUNT(*) FROM site_images WHERE project_id = ?', array($id)),
                'withText' => (int) Database::scalar("SELECT COUNT(*) FROM site_images WHERE project_id = ? AND status = 'ocr_done' AND enabled = 1", array($id)),
                'toRead' => (int) Database::scalar("SELECT COUNT(*) FROM site_images WHERE project_id = ? AND status = 'new' AND enabled = 1", array($id)),
            ),
            'domains' => array_map(function ($d) {
                return $d['domain'];
            }, Database::all('SELECT domain FROM project_domains WHERE project_id = ? ORDER BY id', array($id))),
            'createdAt' => $project['created_at'],
            'updatedAt' => $project['updated_at'],
        );
    }

    public static function siteIdentity($url)
    {
        $parts = parse_url($url);
        if (empty($parts['host'])) return '';
        $scheme = strtolower($parts['scheme'] ?? 'https');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . strtolower($parts['host']) . ':' . $port
            . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    public static function projectByUrl($baseUrl)
    {
        $identity = self::siteIdentity($baseUrl);
        if ($identity === '') return null;
        foreach (self::allProjects() as $project) {
            if (self::siteIdentity($project['base_url']) === $identity) {
                return $project;
            }
        }
        return null;
    }

    public static function projectDetails($projectId)
    {
        $project = self::project($projectId);
        if (!$project) {
            return null;
        }
        return array(
            'project' => $project,
            'pages' => Database::all('SELECT * FROM pages WHERE project_id = ? ORDER BY created_at DESC, id DESC', array((int) $projectId)),
            'domains' => Database::all('SELECT * FROM project_domains WHERE project_id = ? ORDER BY id ASC', array((int) $projectId)),
            'installationToken' => Database::scalar('SELECT token FROM installation_tokens WHERE project_id = ? LIMIT 1', array((int) $projectId)),
        );
    }

    public static function translationRows($projectId, $targetLang = null)
    {
        if ($targetLang) {
            return Database::all(
                'SELECT s.id AS stringId, s.content_hash AS contentHash, s.source_text AS sourceText, s.context_hint AS contextHint,
                        s.word_count AS wordCount, t.id AS translationId, t.target_language AS targetLanguage,
                        t.translated_text AS translatedText, t.status AS status, t.is_reviewed AS isReviewed,
                        t.model_version AS modelVersion
                 FROM source_strings s
                 LEFT JOIN translations t ON s.id = t.string_id AND t.target_language = ?
                 WHERE s.project_id = ?
                 ORDER BY s.id ASC',
                array($targetLang, (int) $projectId)
            );
        }
        return Database::all(
            'SELECT s.id AS stringId, s.content_hash AS contentHash, s.source_text AS sourceText, s.context_hint AS contextHint,
                    s.word_count AS wordCount, t.id AS translationId, t.target_language AS targetLanguage,
                    t.translated_text AS translatedText, t.status AS status, t.is_reviewed AS isReviewed,
                    t.model_version AS modelVersion
             FROM source_strings s
             LEFT JOIN translations t ON s.id = t.string_id
             WHERE s.project_id = ?
             ORDER BY s.id ASC',
            array((int) $projectId)
        );
    }

    public static function saveTranslation($stringId, $targetLanguage, $translatedText, $status = 'draft')
    {
        $source = Database::one('SELECT * FROM source_strings WHERE id = ? LIMIT 1', array((int) $stringId));
        if (!$source) {
            throw new Exception('String not found.');
        }
        $allowed = array('draft', 'approved', 'rejected');
        $assigned = in_array($status, $allowed, true) ? $status : 'draft';
        $translatedText = trim($translatedText);
        if ($translatedText === '') {
            throw new Exception('Translation text cannot be empty.');
        }
        if (!Segments::placeholdersMatch($source['source_text'], $translatedText)) {
            throw new Exception('Keep every <gN>…</gN> marker from the source text and do not add HTML tags.');
        }
        $isReviewed = $assigned === 'approved' ? 1 : 0;
        Database::execute(
            "INSERT INTO translations
                (string_id, target_language, translated_text, status, model_version, is_reviewed, reviewed_by, reviewed_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'human-reviewed', ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                translated_text = VALUES(translated_text),
                status = VALUES(status),
                is_reviewed = VALUES(is_reviewed),
                reviewed_by = VALUES(reviewed_by),
                reviewed_at = VALUES(reviewed_at),
                updated_at = NOW()",
            array((int) $stringId, $targetLanguage, $translatedText, $assigned, $isReviewed, $isReviewed ? Auth::id() : null, $isReviewed ? date('Y-m-d H:i:s') : null)
        );
        return Database::one(
            'SELECT * FROM translations WHERE string_id = ? AND target_language = ? LIMIT 1',
            array((int) $stringId, $targetLanguage)
        );
    }

    public static function createProject($name, $baseUrl, $sourceLanguage, $targetLanguages, $isAutoPublish = false)
    {
        $name = trim($name);
        $baseUrl = trim($baseUrl);
        if ($name === '' || $baseUrl === '') {
            throw new Exception('Project name and website URL are required.');
        }
        $targets = self::normalizeLanguageList($targetLanguages, $sourceLanguage);
        $apiKey = 'wl_' . bin2hex(random_bytes(24));
        $id = Database::insert(
            'INSERT INTO projects (user_id, name, base_url, source_language, target_languages, is_auto_publish, api_key, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            array(self::ownerId(), $name, $baseUrl, $sourceLanguage, json_encode($targets), $isAutoPublish ? 1 : 0, $apiKey)
        );
        self::audit(Auth::id(), (int) $id, 'project_created', array('name' => $name));
        return self::project($id);
    }

    public static function updateProject($id, $name, $baseUrl, $sourceLanguage, $targetLanguages, $isAutoPublish)
    {
        $project = self::accessibleProject($id);
        $targets = self::normalizeLanguageList($targetLanguages, $sourceLanguage);
        Database::execute(
            'UPDATE projects SET name = ?, base_url = ?, source_language = ?, target_languages = ?, is_auto_publish = ?, updated_at = NOW() WHERE id = ?',
            array(trim($name), trim($baseUrl), $sourceLanguage, json_encode($targets), $isAutoPublish ? 1 : 0, (int) $project['id'])
        );
        self::audit(Auth::id(), (int) $project['id'], 'project_updated', array('name' => $name));
        return self::project($id);
    }

    public static function deleteProject($id)
    {
        $project = self::accessibleProject($id);
        Database::execute('DELETE FROM projects WHERE id = ?', array((int) $project['id']));
        self::audit(Auth::id(), null, 'project_deleted', array('name' => $project['name']));
    }

    public static function normalizeLanguageList($value, $sourceLanguage)
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = preg_split('/[\s,]+/', $value);
            }
        }
        if (!is_array($value)) {
            $value = array();
        }
        $source = strtolower(trim($sourceLanguage));
        $out = array();
        foreach ($value as $language) {
            $language = strtolower(trim($language));
            if (preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $language) && $language !== $source && !in_array($language, $out, true)) {
                $out[] = $language;
            }
        }
        if (empty($out)) {
            throw new Exception('Choose at least one target language different from the source language.');
        }
        if (count($out) > 40) {
            throw new Exception('Choose at most 40 languages.');
        }
        return $out;
    }

    public static function addDomain($projectId, $domain)
    {
        $domain = strtolower(trim(preg_replace('#^https?://#', '', $domain)));
        $domain = preg_replace('#[:/].*$#', '', $domain);
        if ($domain === '') {
            return;
        }
        Database::execute(
            'INSERT INTO project_domains (project_id, domain, is_verified, created_at) VALUES (?, ?, 0, NOW()) ON DUPLICATE KEY UPDATE domain = VALUES(domain)',
            array((int) $projectId, $domain)
        );
    }

    public static function audit($userId, $projectId, $eventType, $details = array())
    {
        try {
            Database::execute(
                'INSERT INTO audit_events (user_id, project_id, event_type, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                array($userId ? (int) $userId : null, $projectId ? (int) $projectId : null, $eventType, json_encode($details), Auth::clientIp())
            );
        } catch (Exception $e) {
            error_log('[weblingo] audit failed: ' . $e->getMessage());
        }
    }

    public static function widgetConfig($project)
    {
        $rows = Database::all(
            "SELECT t.target_language AS lang, COUNT(*) AS n, CAST(UNIX_TIMESTAMP(MAX(t.updated_at)) AS CHAR) AS v
             FROM translations t
             INNER JOIN source_strings s ON s.id = t.string_id
             WHERE s.project_id = ? AND t.status = 'approved'
             GROUP BY t.target_language",
            array((int) $project['id'])
        );
        $allowed = array();
        foreach ($project['target_languages'] as $language) {
            $allowed[strtolower($language)] = true;
        }
        $sourceInfo = Languages::info($project['source_language']);
        $widget = ScriptBuilder::settingsFor($project);
        $languages = array(array(
            'code' => $project['source_language'],
            'name' => $sourceInfo['name'],
            'nativeName' => $sourceInfo['nativeName'],
            'rtl' => $sourceInfo['rtl'],
            'flag' => Languages::flagUrl($project['source_language'], $widget['englishFlag']),
            'count' => null,
            'version' => null,
        ));
        $targets = array();
        if ($widget['onDeviceOnly']) {
            $rows = array_map(function ($code) {
                return array('lang' => $code, 'n' => 0, 'v' => 'browser');
            }, array_keys($allowed));
        }
        foreach ($rows as $row) {
            $code = strtolower($row['lang']);
            if ($code === strtolower($project['source_language']) || (!$widget['onDeviceOnly'] && (int) $row['n'] <= 0)) {
                continue;
            }
            if (!empty($allowed) && !isset($allowed[$code])) {
                continue;
            }
            $info = Languages::info($code);
            $targets[] = array(
                'code' => $code,
                'name' => $info['name'],
                'nativeName' => $info['nativeName'],
                'rtl' => $info['rtl'],
                'flag' => Languages::flagUrl($code, $widget['englishFlag']),
                'count' => (int) $row['n'],
                'version' => $row['v'] . '-' . (int) $row['n'],
            );
        }
        usort($targets, function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });
        return array(
            'ok' => true,
            'project' => $project['name'],
            'sourceLanguage' => $project['source_language'],
            'languages' => array_merge($languages, $targets),
            'widget' => $widget,
            'images' => $widget['onDeviceOnly'] ? array() : Images::forWidget($project),
            'pathScope' => Scope::widgetPath($project),
        );
    }

    public static function widgetDictionary($project, $lang)
    {
        $rows = Database::all(
            "SELECT s.content_hash AS hash, t.translated_text AS translatedText
             FROM source_strings s
             INNER JOIN translations t ON s.id = t.string_id AND t.target_language = ? AND t.status = 'approved'
             WHERE s.project_id = ?",
            array($lang, (int) $project['id'])
        );
        $dictionary = array();
        foreach ($rows as $row) {
            $dictionary[$row['hash']] = $row['translatedText'];
        }
        return array(
            'ok' => true,
            'sourceLanguage' => $project['source_language'],
            'targetLanguage' => $lang,
            'isRtl' => Languages::isRtl($lang),
            'translationsCount' => count($rows),
            'dictionary' => $dictionary,
        );
    }

    public static function originAllowed($projectId, $requireOrigin = false)
    {
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : null);
        if (!$origin || $origin === 'null') {
            return array('ok' => !$requireOrigin, 'host' => null);
        }
        $host = parse_url($origin, PHP_URL_HOST);
        if (!$host) {
            return array('ok' => false, 'host' => null);
        }
        $host = strtolower($host);
        $appHost = isset($_SERVER['HTTP_HOST']) ? strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'])) : '';
        $configuredHost = APP_URL !== '' ? strtolower((string) parse_url(APP_URL, PHP_URL_HOST)) : '';
        if (($appHost && $host === $appHost) || ($configuredHost && $host === $configuredHost)) {
            return array('ok' => true, 'host' => $host);
        }
        if (in_array($host, array('localhost', '127.0.0.1'), true) && DEBUG) {
            return array('ok' => true, 'host' => $host);
        }
        $domains = Database::all('SELECT domain FROM project_domains WHERE project_id = ?', array((int) $projectId));
        if (empty($domains)) {
            return array('ok' => !WIDGET_REQUIRE_DOMAINS, 'host' => $host);
        }
        $bare = preg_replace('/^www\./', '', $host);
        foreach ($domains as $domain) {
            $allowed = strtolower(preg_replace('/^www\./', '', preg_replace('#[:/].*$#', '', preg_replace('#^https?://#', '', $domain['domain']))));
            if ($allowed !== '' && ($bare === $allowed || substr($bare, -strlen('.' . $allowed)) === '.' . $allowed)) {
                return array('ok' => true, 'host' => $host);
            }
        }
        return array('ok' => false, 'host' => $host);
    }

    public static function storeMissingStrings($project, $url, $strings)
    {
        $maxPerRequest = 50;
        $maxLength = 2000;
        $maxStrings = 20000;
        $count = (int) Database::scalar('SELECT COUNT(*) FROM source_strings WHERE project_id = ?', array((int) $project['id']));
        if ($count >= $maxStrings) {
            return 0;
        }
        $unique = array();
        foreach (array_slice($strings, 0, $maxPerRequest) as $string) {
            if (!is_string($string)) {
                continue;
            }
            $string = Segments::normalize($string);
            if ($string === '' || strlen($string) > $maxLength) {
                continue;
            }
            if (preg_match('/<(?!\/?g\d+>)/', $string) || preg_match('/&(?!amp;|lt;|gt;)/', $string)) {
                continue;
            }
            if (!Segments::isMeaningful(Segments::toPlainText($string))) {
                continue;
            }
            $unique[Auth::hashSourceText($string)] = $string;
        }
        if (empty($unique)) {
            return 0;
        }
        $hashes = array_keys($unique);
        $placeholders = implode(',', array_fill(0, count($hashes), '?'));
        $existingRows = Database::all(
            "SELECT content_hash FROM source_strings WHERE project_id = ? AND content_hash IN ($placeholders)",
            array_merge(array((int) $project['id']), $hashes)
        );
        $existing = array();
        foreach ($existingRows as $row) {
            $existing[$row['content_hash']] = true;
        }
        $newHashes = array();
        foreach ($unique as $hash => $string) {
            if (isset($existing[$hash])) {
                continue;
            }
            Database::execute(
                'INSERT INTO source_strings (project_id, content_hash, source_text, word_count, context_hint, created_at) VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE content_hash = content_hash',
                array((int) $project['id'], $hash, $string, Segments::wordCount(Segments::toPlainText($string)), 'widget')
            );
            $newHashes[] = $hash;
        }
        $stored = count($newHashes);
        if ($stored && $url) {
            $parts = parse_url($url);
            if ($parts && !empty($parts['host'])) {
                $path = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['path']) ? $parts['path'] : '/');
                Database::execute(
                    'INSERT INTO pages (project_id, url_path, title, extraction_status, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE updated_at = NOW()',
                    array((int) $project['id'], $path, isset($parts['path']) ? $parts['path'] : '/', 'widget')
                );
                $page = Database::one('SELECT id FROM pages WHERE project_id = ? AND url_path = ? LIMIT 1', array((int) $project['id'], $path));
                if ($page) {
                    $placeholders = implode(',', array_fill(0, count($newHashes), '?'));
                    $rows = Database::all(
                        "SELECT id FROM source_strings WHERE project_id = ? AND content_hash IN ($placeholders)",
                        array_merge(array((int) $project['id']), $newHashes)
                    );
                    foreach ($rows as $row) {
                        Database::execute(
                            'INSERT INTO page_strings (page_id, string_id, occurrence_index, created_at) VALUES (?, ?, 0, NOW())',
                            array((int) $page['id'], (int) $row['id'])
                        );
                    }
                }
            }
        }
        return $stored;
    }

    public static function glossary($projectId)
    {
        return Database::all('SELECT * FROM glossary_entries WHERE project_id = ? ORDER BY id ASC', array((int) $projectId));
    }

    public static function addGlossary($projectId, $sourceTerm, $targetTerm, $targetLanguage, $notes = '')
    {
        Database::execute(
            'INSERT INTO glossary_entries (project_id, source_term, target_term, target_language, notes, created_at) VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE target_term = VALUES(target_term), notes = VALUES(notes)',
            array((int) $projectId, trim($sourceTerm), trim($targetTerm), strtolower(trim($targetLanguage)), trim($notes))
        );
    }

    public static function deleteGlossary($projectId, $id)
    {
        Database::execute('DELETE FROM glossary_entries WHERE id = ? AND project_id = ?', array((int) $id, (int) $projectId));
    }

    public static function pages($projectId)
    {
        return Database::all('SELECT * FROM pages WHERE project_id = ? ORDER BY created_at DESC, id DESC', array((int) $projectId));
    }

    public static function pageStrings($pageId)
    {
        return Database::all(
            'SELECT s.* FROM source_strings s INNER JOIN page_strings ps ON ps.string_id = s.id WHERE ps.page_id = ? ORDER BY ps.occurrence_index ASC, ps.id ASC',
            array((int) $pageId)
        );
    }
}
