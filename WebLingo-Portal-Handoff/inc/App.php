<?php

/**
 * WebLingo Translator: front controller.
 *
 *   /                       the website: home page
 *   /guide                  the website: instructions
 *   /login, /logout         sign in to the tool, sign out
 *   /tool                   the tool (single screen, after signing in)
 *   /preview?site=ID        isolated website snapshot for button placement
 *   /download/{id}          standalone .js file for one website
 *   /api/...                JSON API used by the tool and the Node CLI
 *   /api/widget/...         public, read-only API used by widget.js on websites
 */
class App
{
    public static function run()
    {
        $path = current_path();
        $method = request_method();

        try {
            if (SETUP_NEEDED) {
                if (strpos($path, '/api/') === 0) {
                    Response::error('WebLingo is not set up yet. Open the tool address to run Setup.', 503);
                }
                if ($path !== '/setup') {
                    Response::redirect('/setup');
                }
                Setup::handle($method);
                return;
            }
            if (strpos($path, '/api/widget/') === 0) {
                self::handleWidget($method, $path);
                return;
            }
            if (strpos($path, '/api/') === 0) {
                self::handleApi($method, $path);
                return;
            }
            self::handlePage($method, $path);
        } catch (TranslationException $e) {
            if (strpos($path, '/api/') === 0) {
                Response::error($e->getMessage(), $e->retryable ? 503 : 400, array('engine' => true));
            }
            self::renderError($e->getMessage(), $e->retryable ? 503 : 400);
        } catch (Throwable $e) {
            error_log('[weblingo] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $message = DEBUG ? $e->getMessage() : 'Something went wrong. Please try again.';
            if ($e instanceof PDOException) {
                $message = DEBUG ? $e->getMessage() : Database::unavailableMessage($e);
            }
            if (strpos($path, '/api/') === 0) {
                Response::error($message, 500);
            }
            self::renderError($message, 500);
        }
    }

    /* ---------------------------------------------------------------------
     * Pages
     * ------------------------------------------------------------------ */

    private static function handlePage($method, $path)
    {
        if ($path === '/login') {
            self::pageLogin($method);
            return;
        }
        if ($path === '/logout' || $path === '/lock') {
            Auth::lock();
            $_SESSION['login_notice'] = 'You are signed out.';
            Response::redirect('/login');
        }
        if ($method !== 'GET' && $method !== 'HEAD') {
            self::renderError('Method not allowed.', 405);
        }
        if ($path === '/' || $path === '') {
            // Links from before the website existed: /?site=3 opened the tool.
            if (isset($_GET['site']) && ctype_digit((string) $_GET['site'])) {
                Response::redirect('/tool?site=' . $_GET['site']);
            }
            View::render('home', array(
                'title' => 'WebLingo: translate your website',
                'description' => 'WebLingo scans your website, translates it into the languages you choose, and adds a language button to it.',
                'page' => 'home',
                'languageCount' => count(Languages::catalog()) - 1,
                'toolBase' => ScriptBuilder::toolBase(),
            ), 'site');
            return;
        }
        if ($path === '/guide') {
            View::render('guide', array(
                'title' => 'Guide: how to translate a website with WebLingo',
                'description' => 'Step by step: add a website, choose languages, translate, place the language button, test and install.',
                'page' => 'guide',
            ), 'site');
            return;
        }
        if (!in_array($path, array('/tool', '/preview'), true) && !preg_match('#^/download/\d+$#', $path)) {
            self::renderError('Page not found.', 404);
        }
        if (!Auth::toolUnlocked()) {
            $site = isset($_GET['site']) && ctype_digit((string) $_GET['site']) ? '?site=' . $_GET['site'] : '';
            Response::redirect('/login?next=' . rawurlencode($path . $site));
        }
        if ($path === '/preview') {
            $project = self::site((int) ($_GET['site'] ?? 0));
            session_write_close();
            View::partial('preview', array('project' => $project));
            exit;
        }
        if ($path === '/tool') {
            $dbError = null;
            try {
                Installer::ensure();
            } catch (Throwable $e) {
                $dbError = DEBUG ? $e->getMessage() : Database::unavailableMessage($e);
                error_log('[weblingo] install check failed: ' . $e->getMessage());
            }
            View::render('tool', array(
                'title' => APP_NAME,
                'languages' => array_values(array_map(function ($l) {
                    $l['flag'] = url('/assets/flags/' . Languages::flagCountry($l['code']) . '.svg');
                    return $l;
                }, array_filter(Languages::catalog(), function ($l) {
                    return $l['code'] !== 'en';
                }))),
                'toolBase' => ScriptBuilder::toolBase(),
                'dbError' => $dbError,
            ));
            return;
        }
        if (preg_match('#^/download/(\d+)$#', $path, $m)) {
            $project = self::site((int) $m[1]);
            $content = ScriptBuilder::standalone($project);
            header('Content-Type: application/javascript; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . ScriptBuilder::fileName($project) . '"');
            header('Cache-Control: no-store');
            echo $content;
            exit;
        }
        self::renderError('Page not found.', 404);
    }

    private static function pageLogin($method)
    {
        $next = $_POST['next'] ?? ($_GET['next'] ?? '');
        // Only pages of this tool, never another address.
        if (!is_string($next) || !preg_match('#^/(tool|preview|download/\d+)(\?site=\d+)?$#D', $next)) {
            $next = '/tool';
        }
        $error = null;
        $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        if ($method === 'POST') {
            $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            if (!verify_csrf()) {
                $error = 'This page was open too long. Enter your password again.';
            } elseif (Auth::unlock($username, $password)) {
                Response::redirect($next);
            } elseif (Auth::tooManyFailures()) {
                http_response_code(429);
                $error = 'Too many wrong passwords. Wait 15 minutes, then try again.';
            } else {
                http_response_code(401);
                $error = TOOL_USERNAME === '' ? 'That password is not right. Try again.' : 'That login or password is not right. Try again.';
            }
        } elseif (Auth::toolUnlocked()) {
            Response::redirect($next);
        }
        $notice = isset($_SESSION['login_notice']) ? $_SESSION['login_notice'] : null;
        unset($_SESSION['login_notice']);
        header('Cache-Control: no-store');
        View::render('login', array(
            'title' => 'Sign in to WebLingo',
            'page' => 'login',
            'next' => $next,
            'username' => $username,
            'error' => $error,
            'notice' => $error ? null : $notice,
        ), 'site');
    }

    private static function renderError($message, $status = 500)
    {
        http_response_code($status);
        View::render('error', array('title' => APP_NAME, 'message' => $message));
        exit;
    }

    /* ---------------------------------------------------------------------
     * Tool API
     * ------------------------------------------------------------------ */

    private static function handleApi($method, $path)
    {
        if ($path === '/api/health') {
            self::apiHealth();
        }
        if (!Auth::toolUnlocked()) {
            Response::error('The tool is locked. Sign in first.', 401);
        }
        if ($method !== 'GET' && !self::sameOriginWrite()) {
            Response::error('Request blocked: missing or invalid CSRF token.', 403);
        }
        Installer::ensure();

        if ($path === '/api/languages') {
            self::apiLanguages();
        }
        if ($path === '/api/sites') {
            if ($method === 'GET') {
                $sites = array();
                foreach (Repository::allProjects() as $project) {
                    $sites[] = Repository::siteSummary($project);
                }
                Response::json(array('ok' => true, 'sites' => $sites));
            }
            if ($method === 'POST') {
                self::apiCreateSite();
            }
        }
        if (preg_match('#^/api/sites/(\d+)(/[a-z-]+)?$#', $path, $m)) {
            $id = (int) $m[1];
            $action = isset($m[2]) ? $m[2] : '';
            self::apiSite($method, $id, $action);
        }
        if (preg_match('#^/api/jobs/(\d+)/step$#', $path, $m) && $method === 'POST') {
            self::apiJobStep((int) $m[1]);
        }
        // Chrome's built-in translator runs in the staff browser: it claims
        // texts, translates them on the device and sends the results back.
        if (preg_match('#^/api/jobs/(\d+)/claim$#', $path, $m) && $method === 'POST') {
            $body = json_body();
            if (!Pipeline::getJob((int) $m[1])) {
                Response::error('Job not found.', 404);
            }
            $limit = max(1, min(100, isset($body['limit']) ? (int) $body['limit'] : 40));
            $exclude = isset($body['exclude']) && is_array($body['exclude']) ? array_slice($body['exclude'], 0, 5000) : array();
            $result = Pipeline::claimForBrowser((int) $m[1], $limit, $exclude, true, null);
            Response::json(array('ok' => true, 'items' => $result['items'], 'fromMemory' => $result['fromMemory'], 'job' => $result['progress']));
        }
        if (preg_match('#^/api/jobs/(\d+)/results$#', $path, $m) && $method === 'POST') {
            $body = json_body();
            if (!Pipeline::getJob((int) $m[1])) {
                Response::error('Job not found.', 404);
            }
            $results = isset($body['results']) && is_array($body['results']) ? array_slice($body['results'], 0, 200) : array();
            $saved = Pipeline::saveBrowserResults((int) $m[1], $results, true, null, 'chrome-on-device');
            Response::json(array('ok' => true, 'accepted' => $saved['accepted'], 'rejected' => $saved['rejected'], 'job' => $saved['progress']));
        }
        if (preg_match('#^/api/jobs/(\d+)$#', $path, $m) && $method === 'GET') {
            $job = Pipeline::getJobProgress((int) $m[1]);
            if (!$job) {
                Response::error('Job not found.', 404);
            }
            Response::json(array('ok' => true, 'job' => $job));
        }
        Response::error('API route not found.', 404);
    }

    /**
     * Writes need the session CSRF token (browser) or, for the Node CLI,
     * the TOOL_PASSWORD in an X-WebLingo-Password header when one is set.
     */
    private static function sameOriginWrite()
    {
        $header = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
        if ($header !== '' && verify_csrf($header)) {
            return true;
        }
        $cli = isset($_SERVER['HTTP_X_WEBLINGO_CLIENT']) ? $_SERVER['HTTP_X_WEBLINGO_CLIENT'] : '';
        if ($cli === '') {
            return false;
        }
        if (TOOL_PASSWORD === '') {
            return true;
        }
        $password = isset($_SERVER['HTTP_X_WEBLINGO_PASSWORD']) ? $_SERVER['HTTP_X_WEBLINGO_PASSWORD'] : '';
        return hash_equals(TOOL_PASSWORD, (string) $password);
    }

    private static function site($id)
    {
        $project = Repository::project($id);
        if (!$project) {
            Response::error('Website not found.', 404);
        }
        return $project;
    }

    private static function apiHealth()
    {
        $database = false;
        $dbError = null;
        try {
            Installer::ensure();
            $database = true;
        } catch (Throwable $e) {
            $dbError = DEBUG ? $e->getMessage() : 'unavailable';
        }
        $engine = TranslationEngine::health();
        $ok = $database && !empty($engine['online']);
        Response::json(array(
            'ok' => $ok,
            'database' => $database,
            'databaseError' => $dbError,
            'translationEngine' => array(
                'online' => !empty($engine['online']),
                'status' => isset($engine['status']) ? $engine['status'] : 'unknown',
                'latencyMs' => isset($engine['latency_ms']) ? $engine['latency_ms'] : null,
                'error' => isset($engine['error']) ? $engine['error'] : null,
            ),
            'toolLocked' => true,
        ), $ok ? 200 : 503);
    }

    private static function apiLanguages()
    {
        $catalog = array_values(array_filter(Languages::catalog(), function ($l) {
            return $l['code'] !== 'en';
        }));
        try {
            $engine = TranslationEngine::languages(true);
            $targets = null;
            foreach ($engine as $entry) {
                if (isset($entry['code']) && $entry['code'] === 'en' && isset($entry['targets'])) {
                    $targets = array_flip($entry['targets']);
                }
            }
            $out = array();
            foreach ($catalog as $language) {
                $language['flag'] = url('/assets/flags/' . Languages::flagCountry($language['code']) . '.svg');
                $language['available'] = $targets === null || isset($targets[Languages::toEngineCode($language['code'])]);
                $out[] = $language;
            }
            Response::json(array('ok' => true, 'online' => true, 'languages' => $out), 200, array('Cache-Control' => 'private, max-age=300'));
        } catch (Throwable $e) {
            foreach ($catalog as $i => $language) {
                $catalog[$i]['flag'] = url('/assets/flags/' . Languages::flagCountry($language['code']) . '.svg');
                $catalog[$i]['available'] = true;
            }
            Response::json(array('ok' => true, 'online' => false, 'error' => $e->getMessage(), 'languages' => $catalog));
        }
    }

    private static function normalizeSiteUrl($url)
    {
        $url = trim((string) $url);
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            throw new Exception('Enter a valid website address, for example https://example.com');
        }
        return $url;
    }

    private static function apiCreateSite()
    {
        $body = json_body();
        try {
            $url = self::normalizeSiteUrl(isset($body['url']) ? $body['url'] : '');
            $languages = isset($body['languages']) ? $body['languages'] : array();
            $name = isset($body['name']) && trim((string) $body['name']) !== '' ? trim((string) $body['name']) : preg_replace('/^www\./', '', parse_url($url, PHP_URL_HOST));
            $existing = Repository::projectByUrl($url);
            if ($existing) {
                $languages = Repository::normalizeLanguageList($languages, $existing['source_language']);
                $languages = array_values(array_unique(array_merge($existing['target_languages'], $languages)));
                $project = Repository::updateProject($existing['id'], $existing['name'], $existing['base_url'], $existing['source_language'], $languages, true);
                $created = false;
            } else {
                $project = Repository::createProject($name, $url, 'en', $languages, true);
                $created = true;
            }
            self::registerDomain($project['id'], parse_url($url, PHP_URL_HOST));
            if (isset($body['settings']) && is_array($body['settings'])) {
                ScriptBuilder::saveSettings($project['id'], $body['settings']);
                $project = Repository::project($project['id']);
            }
        } catch (TranslationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Response::error($e->getMessage(), 400);
        }
        Response::json(array('ok' => true, 'created' => $created, 'site' => Repository::siteSummary($project)));
    }

    private static function apiSite($method, $id, $action)
    {
        $project = self::site($id);
        $body = $method === 'GET' ? array() : json_body();

        switch ($action) {
            case '':
                if ($method === 'GET') {
                    $ids = Scope::pageIds($project);
                    Response::json(array('ok' => true, 'site' => Repository::siteSummary($project), 'pages' => array_map(function ($p) {
                        return array('id' => (int) $p['id'], 'url' => $p['url_path'], 'title' => $p['title'], 'strings' => (int) $p['string_count'], 'scannedAt' => $p['last_extracted_at']);
                    }, array_values(array_filter(Repository::pages($id), function ($p) use ($ids) {
                        return $ids === null || in_array((int) $p['id'], $ids, true);
                    })))));
                }
                if ($method === 'PUT') {
                    try {
                        $url = isset($body['url']) && trim((string) $body['url']) !== '' ? self::normalizeSiteUrl($body['url']) : $project['base_url'];
                        if (Repository::siteIdentity($url) !== Repository::siteIdentity($project['base_url'])) {
                            throw new Exception('Choose New website to save a different address separately.');
                        }
                        $name = isset($body['name']) && trim((string) $body['name']) !== '' ? $body['name'] : $project['name'];
                        $languages = isset($body['languages']) ? $body['languages'] : $project['target_languages'];
                        $project = Repository::updateProject($id, $name, $url, $project['source_language'], $languages, true);
                        if (isset($body['domains'])) {
                            self::replaceDomains($id, $body['domains']);
                        }
                        self::registerDomain($id, parse_url($url, PHP_URL_HOST));
                    } catch (Throwable $e) {
                        Response::error($e->getMessage(), 400);
                    }
                    Response::json(array('ok' => true, 'site' => Repository::siteSummary(Repository::project($id))));
                }
                if ($method === 'DELETE') {
                    Repository::deleteProject($id);
                    Response::json(array('ok' => true));
                }
                break;

            case '/discover':
                if ($method !== 'POST') {
                    break;
                }
                self::apiDiscover($project, $body);
                break;

            case '/scan':
                if ($method !== 'POST') {
                    break;
                }
                $url = isset($body['url']) ? trim((string) $body['url']) : '';
                if ($url === '') {
                    Response::error('url is required.', 400);
                }
                try {
                    $fetched = self::fetchProjectPage($project, $url);
                    $extraction = Extractor::extract($fetched['html'], $url, $fetched['finalUrl']);
                    if (PortalSession::get($id) !== null) {
                        $extraction['links'] = array_merge($extraction['links'], PortalSession::appLinks($project, $fetched['html'], $fetched['finalUrl']));
                    }
                } catch (Throwable $e) {
                    Response::json(array('ok' => false, 'url' => $url, 'error' => $e->getMessage()));
                }
                $stored = Pipeline::storeExtraction($id, $extraction, self::pageStatus($project, $extraction));
                $images = Images::recordFound($id, $extraction['finalUrl'], $extraction['images']);
                self::rememberSwitchers($id, $extraction['switchers'], $extraction['finalUrl']);
                Response::json(array(
                    'ok' => true,
                    'url' => $extraction['finalUrl'],
                    'title' => $stored['page']['title'],
                    'strings' => (int) $extraction['stringCount'],
                    'images' => $images,
                    'links' => array_slice(self::crawlableLinks($extraction['links'], $project), 0, 300),
                    'switchers' => $extraction['switchers'],
                    'clientRendered' => !empty($extraction['likelyClientRendered']),
                ));
                break;

            case '/images':
                if ($method === 'GET') {
                    Response::json(array('ok' => true, 'images' => Images::listForTool($id), 'pending' => Images::pendingOcr($id)));
                }
                if ($method !== 'POST') {
                    break;
                }
                $imageId = isset($body['imageId']) ? (int) $body['imageId'] : 0;
                $action = isset($body['action']) ? (string) $body['action'] : '';
                try {
                    if ($action === 'ocr') {
                        $result = Images::saveOcr($id, $imageId, isset($body['width']) ? $body['width'] : 0, isset($body['height']) ? $body['height'] : 0,
                            isset($body['lines']) && is_array($body['lines']) ? $body['lines'] : array(), !empty($body['failed']));
                        Response::json(array('ok' => true, 'image' => $result));
                    }
                    if ($action === 'enable' || $action === 'disable') {
                        Images::setEnabled($id, $imageId, $action === 'enable');
                    } elseif ($action === 'reset') {
                        Images::resetOcr($id, $imageId);
                    } elseif ($action === 'deleteOverride') {
                        Images::deleteOverride($id, $imageId, strtolower((string) (isset($body['lang']) ? $body['lang'] : '')));
                    } else {
                        Response::error('Unknown action.', 400);
                    }
                } catch (Throwable $e) {
                    Response::error($e->getMessage(), 400);
                }
                Response::json(array('ok' => true, 'images' => Images::listForTool($id)));
                break;

            case '/image-proxy':
                if ($method !== 'GET') {
                    break;
                }
                try {
                    $img = Images::proxy($id, isset($_GET['image']) ? (int) $_GET['image'] : 0);
                } catch (Throwable $e) {
                    Response::error($e->getMessage(), 422);
                }
                header('Content-Type: ' . $img['type']);
                header('Cache-Control: private, max-age=600');
                header('X-Content-Type-Options: nosniff');
                echo $img['body'];
                exit;

            case '/image-upload':
                if ($method !== 'POST') {
                    break;
                }
                try {
                    $url = Images::saveOverride($id, isset($_POST['imageId']) ? (int) $_POST['imageId'] : 0,
                        strtolower(trim(isset($_POST['lang']) ? (string) $_POST['lang'] : '')), isset($_FILES['file']) ? $_FILES['file'] : null);
                } catch (Throwable $e) {
                    Response::error($e->getMessage(), 400);
                }
                Response::json(array('ok' => true, 'url' => $url, 'images' => Images::listForTool($id)));
                break;

            case '/jobs':
                if ($method !== 'POST') {
                    break;
                }
                $languages = isset($body['languages']) ? $body['languages'] : $project['target_languages'];
                try {
                    $languages = Repository::normalizeLanguageList($languages, $project['source_language']);
                } catch (Throwable $e) {
                    Response::error($e->getMessage(), 400);
                }
                $jobs = array();
                foreach ($languages as $language) {
                    $job = Pipeline::createJob($id, $language, null);
                    $jobs[] = array('id' => (int) $job['id'], 'language' => $language, 'status' => $job['status'], 'total' => (int) $job['total_strings']);
                }
                Repository::audit(null, $id, 'translation_started', array('languages' => $languages));
                Response::json(array('ok' => true, 'jobs' => $jobs));
                break;

            case '/translations':
                if ($method === 'GET') {
                    $lang = isset($_GET['lang']) ? strtolower(trim($_GET['lang'])) : '';
                    if (!preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $lang)) {
                        Response::error('lang is required.', 400);
                    }
                    $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
                    $rows = Repository::translationRows($id, $lang);
                    if ($q !== '') {
                        $rows = array_values(array_filter($rows, function ($r) use ($q) {
                            return stripos($r['sourceText'], $q) !== false || stripos((string) $r['translatedText'], $q) !== false;
                        }));
                    }
                    Response::json(array('ok' => true, 'total' => count($rows), 'rows' => array_slice($rows, 0, 500)));
                }
                if ($method === 'POST') {
                    $stringId = isset($body['stringId']) ? (int) $body['stringId'] : 0;
                    $lang = isset($body['lang']) ? strtolower(trim((string) $body['lang'])) : '';
                    $source = Database::one('SELECT project_id FROM source_strings WHERE id = ? LIMIT 1', array($stringId));
                    if (!$source || (int) $source['project_id'] !== $id) {
                        Response::error('Text not found for this website.', 404);
                    }
                    try {
                        $row = Repository::saveTranslation($stringId, $lang, isset($body['text']) ? (string) $body['text'] : '', 'approved');
                    } catch (Throwable $e) {
                        Response::error($e->getMessage(), 400);
                    }
                    Response::json(array('ok' => true, 'translation' => $row));
                }
                break;

            case '/settings':
                if ($method !== 'PUT' && $method !== 'POST') {
                    break;
                }
                try {
                    $settings = ScriptBuilder::saveSettings($id, $body);
                } catch (Throwable $e) {
                    Response::error($e->getMessage(), 400);
                }
                Response::json(array('ok' => true, 'settings' => $settings));
                break;

            case '/scripts':
                if ($method !== 'GET') {
                    break;
                }
                Response::json(array(
                    'ok' => true,
                    'loader' => ScriptBuilder::loaderTag($project),
                    'wordpress' => ScriptBuilder::wordpressSnippet($project),
                    'consoleLoader' => ScriptBuilder::consoleLoader($project),
                    'consoleUrl' => url('/api/sites/' . $id . '/console'),
                    'downloadUrl' => url('/download/' . $id),
                    'placeholder' => '<div id="weblingo-switcher"></div>',
                    'builds' => ScriptBuilder::builds($id),
                ));
                break;

            case '/console':
                if ($method !== 'GET') {
                    break;
                }
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                echo ScriptBuilder::consoleScript($project);
                exit;

            case '/preview-data':
                if ($method !== 'GET') {
                    break;
                }
                $data = ScriptBuilder::presetData($project);
                Response::json(array('ok' => true, 'key' => $project['api_key'], 'config' => $data['config'], 'dictionaries' => $data['dictionaries']));
                break;

            case '/check':
                if ($method !== 'POST') {
                    break;
                }
                try {
                    $result = ScriptBuilder::checkInstall($project, isset($body['url']) && $body['url'] !== '' ? (string) $body['url'] : null);
                } catch (Throwable $e) {
                    Response::error($e->getMessage(), 422);
                }
                $result['ok'] = true;
                Response::json($result);
                break;

            // Pages behind a login: sign in with a test account (see PortalSession).
            case '/portal-login':
                if ($method === 'GET') {
                    Response::json(array('ok' => true, 'session' => PortalSession::status($id)));
                }
                if ($method !== 'POST') {
                    break;
                }
                $do = isset($body['action']) ? (string) $body['action'] : 'login';
                try {
                    if ($do === 'logout') {
                        PortalSession::forget($id);
                        $status = PortalSession::status($id);
                    } elseif ($do === 'cookie') {
                        $status = PortalSession::useCookieHeader($project, isset($body['cookie']) ? $body['cookie'] : '');
                    } else {
                        $status = PortalSession::login($project, isset($body['loginUrl']) ? $body['loginUrl'] : '',
                            isset($body['username']) ? $body['username'] : '', isset($body['password']) ? $body['password'] : '');
                    }
                } catch (Throwable $e) {
                    // The reason only, never the password: helps to find out later why a portal refused.
                    Repository::audit(null, $id, 'portal_sign_in_failed', array('reason' => mb_substr($e->getMessage(), 0, 400)));
                    Response::error($e->getMessage(), 422);
                }
                Response::json(array('ok' => true, 'session' => $status));
                break;
        }
        Response::error('Method not allowed.', 405);
    }

    private static function fetchProjectPage($project, $url)
    {
        @set_time_limit(180); // slow portals: on Windows waiting for the website counts too
        if (ScriptBuilder::settingsFor($project)['onDeviceOnly']) {
            throw new Exception('This project translates in the signed-in browser. Open Test & install.');
        }
        if (!Scope::allows($project, $url)) {
            throw new Exception('This page is outside the chosen link (' . Scope::summary($project)['label'] . ').');
        }
        // Signed in with a test account? Then the scan uses that session.
        $signedIn = PortalSession::apply($project);
        try {
            $fetched = Extractor::fetchHtml($url);
        } finally {
            PortalSession::persist($project);
        }
        $isLogin = $signedIn && PortalSession::isSignInPage($project, $fetched);
        $allowed = Scope::allows($project, $fetched['finalUrl']);
        if ($signedIn && ($isLogin || !$allowed)) {
            // A link to the sign-in page itself (e.g. the logo links to "/") or back to
            // the public website: skip that page only, as long as the portal still opens.
            if (PortalSession::stillSignedIn($project)) {
                throw new Exception($isLogin ? 'This is the portal\'s sign-in page, not a page of the portal. Skipped.'
                    : 'This page leads to the public website (' . $fetched['finalUrl'] . '), not to the portal. Skipped.');
            }
            PortalSession::forget($project['id']);
            throw new Exception('The portal does not open any more: the test session has expired. Sign in again in step 3.');
        }
        if (!$allowed) {
            throw new Exception('The website sent the visitor away from this link, to ' . $fetched['finalUrl']
                . '. This page needs a login: sign in with a test account in step 3 (Pages behind a login), then start again.');
        }
        return $fetched;
    }

    private static function apiDiscover($project, $body)
    {
        $maxPages = isset($body['maxPages']) ? (int) $body['maxPages'] : 10;
        $maxPages = max(1, min($maxPages, MAX_PAGES_PER_SITE));
        $start = isset($body['url']) && trim((string) $body['url']) !== '' ? trim((string) $body['url']) : $project['base_url'];
        try {
            $fetched = self::fetchProjectPage($project, $start);
            $extraction = Extractor::extract($fetched['html'], $start, $fetched['finalUrl']);
            if (PortalSession::get($project['id']) !== null) {
                $extraction['links'] = array_merge($extraction['links'], PortalSession::appLinks($project, $fetched['html'], $fetched['finalUrl']));
            }
        } catch (Throwable $e) {
            Response::error('Could not open ' . $start . ': ' . $e->getMessage(), 422);
        }
        $stored = Pipeline::storeExtraction($project['id'], $extraction, self::pageStatus($project, $extraction));
        Images::recordFound($project['id'], $extraction['finalUrl'], $extraction['images']);
        Database::execute('UPDATE projects SET detected = NULL WHERE id = ?', array((int) $project['id']));
        self::rememberSwitchers($project['id'], $extraction['switchers'], $extraction['finalUrl']);
        $sitemap = array();
        try {
            $sitemap = Extractor::sitemapUrls($extraction['finalUrl']);
        } catch (Throwable $e) {
            $sitemap = array();
        }
        $final = $extraction['finalUrl'];
        $finalNoHash = preg_replace('/#.*$/', '', $final);
        // Links on the home page first (what visitors reach first), then the
        // sitemap. The tool also follows links found on every scanned page.
        $pages = array();
        $links = self::crawlableLinks($extraction['links'], $project);
        $sitemap = self::crawlableLinks($sitemap, $project, true);
        // The whole website, started from a page in it: the home page belongs to it too.
        if (Scope::hasPath($project) && !Scope::isSection($project) && Scope::setting($project) === 'site') {
            array_unshift($links, Extractor::resolveUrl($final, '/'));
        }
        foreach (array_merge($links, $sitemap) as $link) {
            if (rtrim($link, '/') === rtrim($finalNoHash, '/')) {
                continue;
            }
            $pages[$link] = true;
            if (count($pages) >= 300) {
                break;
            }
        }
        Response::json(array(
            'ok' => true,
            'home' => array(
                'url' => $final,
                'title' => $stored['page']['title'],
                'strings' => (int) $extraction['stringCount'],
                'clientRendered' => !empty($extraction['likelyClientRendered']),
            ),
            'pages' => array_keys($pages),
            'maxPages' => $maxPages,
            'linksFound' => count($links),
            'sitemapPages' => count($sitemap),
            'images' => count($extraction['images']),
            'switchers' => $extraction['switchers'],
        ));
    }

    /** Pages outside the chosen folder that belong to the portal are marked, so they stay in the project. */
    private static function pageStatus($project, $extraction)
    {
        return Scope::contains($project, $extraction['finalUrl']) ? 'extracted' : Scope::PORTAL_PAGE;
    }

    /** @param bool $publicList The links are from the public sitemap: no portal pages to look for. */
    private static function crawlableLinks($links, $project, $publicList = false)
    {
        $signedIn = PortalSession::get($project['id']) !== null;
        $projectUrl = $project['base_url'];
        $out = array();
        $outside = array();
        foreach ((array) $links as $link) {
            $link = Scope::normalize(preg_replace('/#.*$/', '', (string) $link));
            if ($link === '' || preg_match('/\.(pdf|jpe?g|png|gif|webp|svg|zip|docx?|xlsx?|pptx?|mp4|mp3|xml|json|css|js)(\?|$)/i', $link)
                || preg_match('#/(wp-admin|wp-login\.php|cart|checkout|my-account|login|logout|feed)(/|$)#i', $link)) {
                continue;
            }
            // Signed in with a test account: never open links that end the
            // session or change data (the scanner only reads pages).
            if ($signedIn && preg_match('#(log-?out|sign-?out|log-?off|sign-?off|delete|remove|destroy|unsubscribe|deactivate|cancel|revoke|reset)|/api/#i', $link)) {
                continue;
            }
            if ($signedIn && !Extractor::sameOrigin($projectUrl, $link)) continue;
            if (Scope::contains($project, $link)) $out[$link] = true;
            elseif ($signedIn && !$publicList) $outside[$link] = true;
        }
        // Signed in: menu links outside the folder of the start link, when they need the sign-in too.
        return array_merge(array_keys($out), $outside ? PortalSession::portalPages($project, array_keys($outside)) : array());
    }

    /** Keeps the language switchers found on the site's pages (deduplicated). */
    private static function rememberSwitchers($projectId, $switchers, $pageUrl)
    {
        if (empty($switchers)) {
            return;
        }
        $current = Database::scalar('SELECT detected FROM projects WHERE id = ?', array((int) $projectId));
        $data = $current ? json_decode($current, true) : array();
        $list = isset($data['switchers']) && is_array($data['switchers']) ? $data['switchers'] : array();
        foreach ($switchers as $sw) {
            $key = $sw['name'] . '|' . $sw['selector'];
            $exists = false;
            foreach ($list as $item) {
                if ($item['name'] . '|' . $item['selector'] === $key) {
                    $exists = true;
                }
            }
            if (!$exists && count($list) < 10) {
                $list[] = array('name' => $sw['name'], 'selector' => $sw['selector'], 'page' => $pageUrl);
            }
        }
        Database::execute('UPDATE projects SET detected = ? WHERE id = ?', array(json_encode(array('switchers' => $list), JSON_UNESCAPED_SLASHES), (int) $projectId));
    }

    private static function apiJobStep($id)
    {
        $job = Pipeline::getJob($id);
        if (!$job) {
            Response::error('Job not found.', 404);
        }
        try {
            $result = Pipeline::runJobStep($id, true, null, 8000, 8);
        } catch (TranslationException $e) {
            Response::error($e->getMessage(), $e->retryable ? 503 : 400, array('engine' => true));
        }
        Response::json(array('ok' => true, 'job' => $result['progress']));
    }

    /* ---------------------------------------------------------------------
     * Public widget API (read-only, CORS)
     * ------------------------------------------------------------------ */

    private static function handleWidget($method, $path)
    {
        if ($method === 'OPTIONS') {
            Response::noContent(204, array(
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type',
                'Access-Control-Max-Age' => '86400',
                'Vary' => 'Origin',
            ));
        }

        try {
            if (preg_match('#^/api/widget/p/([^/]+)/config$#', $path, $m) && $method === 'GET') {
                $project = self::widgetProject($m[1]);
                self::widgetOrigin($project);
                header('Cache-Control: public, max-age=30');
                Response::widgetJson(Repository::widgetConfig($project), 200, array('Cache-Control' => 'public, max-age=30'));
            }
            if (preg_match('#^/api/widget/p/([^/]+)/t/([^/]+)/([^/]+)$#', $path, $m) && $method === 'GET') {
                $project = self::widgetProject($m[1]);
                $lang = strtolower(urldecode($m[2]));
                if (!preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $lang)) {
                    Response::widgetJson(array('error' => 'Invalid language code.'), 400, array('Cache-Control' => 'no-store'));
                }
                self::widgetOrigin($project);
                if (ScriptBuilder::settingsFor($project)['onDeviceOnly']) {
                    Response::widgetJson(array('error' => 'Browser-only project.'), 403, array('Cache-Control' => 'no-store'));
                }
                // The version is in the URL, so the response can be cached for a day.
                Response::widgetJson(Repository::widgetDictionary($project, $lang), 200, array('Cache-Control' => 'public, max-age=86400'));
            }
            if ($path === '/api/widget/missing' && $method === 'POST') {
                self::apiWidgetMissing();
            }
            if ($path === '/api/widget/translate' && $method === 'POST') {
                $raw = file_get_contents('php://input');
                $body = strlen($raw) <= 120000 ? json_decode($raw, true) : null;
                if (!is_array($body)) {
                    Response::widgetJson(array('error' => 'Invalid request.'), 400, array('Cache-Control' => 'no-store'));
                }
                $project = self::widgetProject(isset($body['key']) ? (string) $body['key'] : '');
                if (ScriptBuilder::settingsFor($project)['onDeviceOnly']) {
                    Response::widgetJson(array('error' => 'Browser-only project.'), 403, array('Cache-Control' => 'no-store'));
                }
                $origin = Repository::originAllowed($project['id'], true);
                if (empty($origin['ok'])) {
                    Response::widgetJson(array('error' => 'Origin not allowed.'), 403, array('Cache-Control' => 'no-store'));
                }
                $result = LiveTranslate::handle($project, isset($body['lang']) ? (string) $body['lang'] : '',
                    isset($body['strings']) ? $body['strings'] : array(), isset($body['url']) ? (string) $body['url'] : '');
                $result['ok'] = true;
                Response::widgetJson($result, 200, array('Cache-Control' => 'no-store'));
            }
        } catch (WidgetHttpError $e) {
            Response::widgetJson(array('error' => $e->getMessage()), $e->status, array('Cache-Control' => 'no-store'));
        } catch (Throwable $e) {
            error_log('[weblingo] widget error: ' . $e->getMessage());
            Response::widgetJson(array('error' => 'Widget data is unavailable.'), 500, array('Cache-Control' => 'no-store'));
        }
        Response::widgetJson(array('error' => 'Widget route not found.'), 404);
    }

    private static function widgetProject($key)
    {
        $key = urldecode((string) $key);
        if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $key)) {
            throw new WidgetHttpError('Unknown project key.', 404);
        }
        $project = Repository::projectByKey($key);
        if (!$project) {
            throw new WidgetHttpError('Unknown project key.', 404);
        }
        return $project;
    }

    private static function widgetOrigin($project)
    {
        $origin = Repository::originAllowed($project['id'], false);
        if (empty($origin['ok'])) {
            $host = $origin['host'] ? $origin['host'] : 'unknown';
            throw new WidgetHttpError("Domain '" . $host . "' is not authorized for this website. Add it in the WebLingo tool.", 403);
        }
    }

    private static function apiWidgetMissing()
    {
        $raw = file_get_contents('php://input');
        if (strlen($raw) > 120000) {
            Response::widgetJson(array('error' => 'Payload too large.'), 413);
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            Response::widgetJson(array('error' => 'Invalid JSON.'), 400);
        }
        $key = isset($body['key']) ? (string) $body['key'] : '';
        $strings = isset($body['strings']) && is_array($body['strings']) ? $body['strings'] : null;
        if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $key) || $strings === null) {
            Response::widgetJson(array('error' => 'Invalid request.'), 400);
        }
        $project = Repository::projectByKey($key);
        if (!$project) {
            Response::widgetJson(array('error' => 'Unknown project key.'), 404);
        }
        if (ScriptBuilder::settingsFor($project)['onDeviceOnly']) {
            Response::widgetJson(array('error' => 'Browser-only project.'), 403, array('Cache-Control' => 'no-store'));
        }
        $origin = Repository::originAllowed($project['id'], true);
        if (empty($origin['ok'])) {
            Response::widgetJson(array('error' => 'Origin not allowed.'), 403, array('Cache-Control' => 'no-store'));
        }
        $url = isset($body['url']) ? (string) $body['url'] : '';
        try {
            $stored = Repository::storeMissingStrings($project, $url, $strings);
        } catch (Throwable $e) {
            error_log('[weblingo] missing strings failed: ' . $e->getMessage());
            Response::widgetJson(array('error' => 'Could not record strings.'), 500, array('Cache-Control' => 'no-store'));
        }
        Response::widgetJson(array('ok' => true, 'stored' => (int) $stored), 200, array('Cache-Control' => 'no-store'));
    }

    /* ---------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------ */

    private static function registerDomain($projectId, $domain)
    {
        $domain = strtolower(trim((string) $domain));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = preg_replace('#[:/].*$#', '', $domain);
        $domain = preg_replace('/^www\./', '', $domain);
        if ($domain === '' || !preg_match('/^[a-z0-9.-]+$/', $domain)) {
            return;
        }
        Database::execute(
            'INSERT INTO project_domains (project_id, domain, is_verified, created_at) VALUES (?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE is_verified = 1',
            array((int) $projectId, $domain)
        );
    }

    private static function replaceDomains($projectId, $domains)
    {
        if (is_string($domains)) {
            $domains = preg_split('/[\s,]+/', $domains);
        }
        if (!is_array($domains)) {
            $domains = array();
        }
        Database::execute('DELETE FROM project_domains WHERE project_id = ?', array((int) $projectId));
        foreach ($domains as $domain) {
            self::registerDomain($projectId, $domain);
        }
    }
}

class WidgetHttpError extends Exception
{
    public $status;

    public function __construct($message, $status = 400)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}
