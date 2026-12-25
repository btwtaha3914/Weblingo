<?php

/**
 * Pages behind a login ("portal").
 *
 * The tool signs in to the portal on the server with a TEST account (a dummy
 * email + password made for this purpose), keeps the portal's session cookies
 * in the tool's own PHP session, and then scans the signed-in pages exactly
 * like public pages: same extractor, same translation pipeline, same scripts.
 *
 *  - The password is used once, for the sign-in request, and never stored.
 *  - The cookies live only in the staff member's tool session (they are gone
 *    when the browser session ends or "Forget session" is clicked).
 *  - When the sign-in needs a code, captcha or Google/Microsoft login, the
 *    staff member can sign in in their own browser and paste the Cookie header.
 */
class PortalSession
{
    const KEY = 'weblingo_portal';

    public static function get($projectId)
    {
        $all = isset($_SESSION[self::KEY]) && is_array($_SESSION[self::KEY]) ? $_SESSION[self::KEY] : array();
        return isset($all[(int) $projectId]) ? $all[(int) $projectId] : null;
    }

    /** Public summary for the tool screen (never the cookie values). */
    public static function status($projectId)
    {
        $s = self::get($projectId);
        if (!$s) {
            return array('active' => false);
        }
        return array(
            'active' => true,
            'method' => $s['method'],
            'user' => $s['user'],
            'since' => gmdate('Y-m-d H:i', $s['at']) . ' UTC',
            'cookies' => count($s['cookies']),
            'home' => isset($s['home']) ? $s['home'] : null,
        );
    }

    /** Use the project's session cookies (if any) for the following fetches. */
    public static function apply($project)
    {
        $s = self::get($project['id']);
        Extractor::setCookieJar($s ? $s['cookies'] : null, $s ? $s['site'] : null);
        return (bool) $s;
    }

    /** Keeps cookies the portal refreshed during the fetches, then stops using them. */
    public static function persist($project)
    {
        $s = self::get($project['id']);
        $jar = Extractor::cookieJar();
        if ($s && is_array($jar) && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::KEY][(int) $project['id']]['cookies'] = $jar;
        }
        Extractor::setCookieJar(null, null);
    }

    public static function forget($projectId)
    {
        if (isset($_SESSION[self::KEY][(int) $projectId])) {
            unset($_SESSION[self::KEY][(int) $projectId]);
        }
    }

    /**
     * Opens the sign-in page, fills its form with the test account and sends it,
     * then checks that the portal page opens without the sign-in form.
     */
    public static function login($project, $loginUrl, $username, $password)
    {
        @set_time_limit(180);
        $username = trim((string) $username);
        $password = (string) $password;
        if ($username === '' || $password === '') {
            throw new Exception('Enter the test email (or username) and password.');
        }
        $loginUrl = trim((string) $loginUrl) !== '' ? self::normalize($loginUrl) : $project['base_url'];
        $site = self::sameSite($project, $loginUrl);

        Extractor::setCookieJar(array(), $site);
        try {
            $page = Extractor::fetchHtml($loginUrl, max(EXTRACTION_TIMEOUT, 15000));
            self::sameSite($project, $page['finalUrl']);
            $form = self::findLoginForm($page['html'], $page['finalUrl']);
            if (!$form) {
                throw new Exception('No sign-in form with a password field was found at ' . $page['finalUrl']
                    . '. Enter the exact sign-in page address. If the sign-in is built with JavaScript or needs a code, use “Paste a session cookie” below.');
            }
            if ($form['userField'] === null) {
                throw new Exception('The sign-in form has no email or username field that WebLingo recognises. Use “Paste a session cookie” below.');
            }
            self::sameSite($project, $form['action']);
            $fields = $form['fields'];
            $fields[$form['userField']] = $username;
            $fields[$form['passwordField']] = $password;
            // Like a browser: post the form. Many JavaScript sign-ins (React, Next.js,
            // Vue...) only accept the same fields as JSON, so a POST that does not
            // sign in is sent once more as JSON, starting from the same cookies.
            // Others have no target in the form: the page's script sends the fields to its
            // own address with extra fields. Those requests are tried first then.
            $attempts = array();
            if (!$form['hasTarget']) {
                foreach (self::scriptSignIns($page['html'], $page['finalUrl']) as $request) {
                    if (Extractor::siteOf(parse_url($request['url'], PHP_URL_HOST)) !== $site) continue;
                    $attempts[] = $request;
                }
            }
            $attempts = array_merge($attempts, $form['method'] === 'get' ? array('get') : array('form', 'json'));
            $startJar = Extractor::cookieJar();
            $home = null;
            $error = null;
            foreach ($attempts as $attempt) {
                Extractor::setCookieJar($startJar, $site);
                $refusal = '';
                $accepted = false;
                try {
                    if (is_array($attempt)) {
                        $answer = Extractor::submitForm($attempt['url'], array_merge($fields, $attempt['extra']), $page['finalUrl'], null, $attempt['json'], true);
                        $refusal = self::refusal($answer['html']);
                        $accepted = $refusal === '' && preg_match('/success|"ok"\s*:\s*true/i', substr($answer['html'], 0, 200));
                    } elseif ($attempt === 'get') {
                        $sep = strpos($form['action'], '?') === false ? '?' : '&';
                        Extractor::fetchHtml($form['action'] . $sep . http_build_query($fields, '', '&'), 15000);
                    } else {
                        Extractor::submitForm($form['action'], $fields, $page['finalUrl'], null, $attempt === 'json');
                    }
                    if (!Extractor::cookieJar()) {
                        throw new Exception('The portal did not start a session (no cookie was set). Use “Paste a session cookie” below.');
                    }
                    $home = self::verify($project);
                    $error = null;
                    break;
                } catch (Exception $e) {
                    if ($refusal !== '') {
                        // The website checked the account and said no: do not try other ways.
                        $error = new Exception('The portal refused the sign-in: “' . $refusal . '”. Check the test email (or username) and password.');
                        break;
                    }
                    if ($accepted) {
                        $error = new Exception('The website accepted the email and password, but the portal did not open. ' . $e->getMessage());
                        break;
                    }
                    if (preg_match('/HTTP 4\d\d/', $e->getMessage())) {
                        $e = new Exception('The portal refused the sign-in (' . rtrim($e->getMessage(), '.') . '). Check the test email and password.');
                    }
                    // Keep the most useful reason: an answer where the portal checked the
                    // password (401/403, sign-in page shown again) beats "bad request".
                    if ($error === null || self::errorRank($e) > self::errorRank($error)) {
                        $error = $e;
                    }
                }
            }
            if ($error !== null) {
                throw $error;
            }
        } finally {
            $jar = Extractor::cookieJar();
            Extractor::setCookieJar(null, null);
        }
        $_SESSION[self::KEY][(int) $project['id']] = array(
            'method' => 'form', 'user' => $username, 'site' => $site, 'cookies' => $jar, 'at' => time(), 'home' => $home,
        );
        Repository::audit(null, $project['id'], 'portal_signed_in', array('user' => $username, 'method' => 'form'));
        return self::status($project['id']);
    }

    /** Uses a Cookie header copied from a browser where the test account is signed in. */
    public static function useCookieHeader($project, $header)
    {
        $header = trim(preg_replace('/^\s*cookie\s*:/i', '', (string) $header));
        $jar = array();
        foreach (preg_split('/;\s*|\r?\n/', $header) as $pair) {
            if (preg_match('/^\s*([^=\s;]+)=(.*)$/', $pair, $m) && strlen($m[1]) <= 200) {
                $jar[$m[1]] = trim($m[2]);
            }
        }
        if (!$jar || strlen($header) > 16000) {
            throw new Exception('Paste the Cookie header, for example: sessionid=abc123; csrftoken=xyz');
        }
        $site = Extractor::siteOf(parse_url($project['base_url'], PHP_URL_HOST));
        Extractor::setCookieJar($jar, $site);
        try {
            $home = self::verify($project);
            $jar = Extractor::cookieJar();
        } finally {
            Extractor::setCookieJar(null, null);
        }
        $_SESSION[self::KEY][(int) $project['id']] = array(
            'method' => 'cookie', 'user' => 'pasted session', 'site' => $site, 'cookies' => $jar, 'at' => time(), 'home' => $home,
        );
        Repository::audit(null, $project['id'], 'portal_signed_in', array('method' => 'cookie'));
        return self::status($project['id']);
    }

    /**
     * Sign-in forms without a normal target: the page's JavaScript sends the
     * fields to an address of its own, often with a command such as
     * cmd_id=LOGINUSER. Reads those requests from the page's scripts.
     * Returns [url, extra fields, sends JSON], best match first.
     */
    public static function scriptSignIns($html, $pageUrl)
    {
        $sources = array();
        if (preg_match_all('#<script(?![^>]*\ssrc=)[^>]*>(.*?)</script>#is', (string) $html, $m)) {
            $sources = $m[1];
        }
        $files = array_filter(Extractor::scriptFiles($html, $pageUrl), function ($file) {
            return !preg_match('#(jquery|bootstrap|swiper|gsap|flatpickr|select2?|isotope|matter|circle-progress|imagesloaded|popper|slick|owl|translations|weblingo)[^/]*$#i', $file);
        });
        usort($files, function ($a, $b) {
            $rank = function ($f) { return preg_match('#(log-?in|sign-?in|auth|account|user)[^/]*$#i', $f) ? 0 : 1; };
            return $rank($a) - $rank($b);
        });
        $deadline = microtime(true) + 20;
        foreach (array_slice($files, 0, 12) as $file) {
            if (microtime(true) > $deadline) break;
            try {
                $sources[] = Extractor::fetchHtml($file, 8000)['html'];
            } catch (Exception $e) {
                continue;
            }
        }
        $other = '/regist|sign-?up|forg[oe]t|frgt|reset|otp|verif|google|facebook|log-?out|sign-?out/i';
        $login = '/log-?in|sign-?in|authenticat/i';
        $found = array();
        foreach ($sources as $js) {
            $js = preg_replace('#/\*.*?\*/#s', ' ', $js) ?? $js;
            if (!preg_match_all('#(?:\bfetch\s*\(|\.post\s*\(|\burl\s*[:=]|\.open\s*\(\s*["\']POST["\']\s*,)\s*(["\'`])([^"\'`\s<>]{1,200})\1#i', $js, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) continue;
            foreach ($m as $hit) {
                $target = $hit[2][0];
                $at = $hit[0][1];
                if (strpos($target, '${') !== false || preg_match('#\.(js|css|json|svg|png)(\?|$)#i', $target)) continue;
                // Only the code of the same function, around the request.
                $before = substr($js, max(0, $at - 900), min(900, $at));
                if (preg_match_all('/\bfunction\b\s*\w*\s*\(/', $before, $f, PREG_OFFSET_CAPTURE)) {
                    $last = end($f[0]);
                    $before = substr($before, $last[1]);
                }
                $after = substr($js, $at + strlen($hit[0][0]), 700);
                if (preg_match('/\bfunction\s+\w+\s*\(|addEventListener\s*\(/', $after, $f, PREG_OFFSET_CAPTURE)) {
                    $after = substr($after, 0, $f[0][1]);
                }
                $code = $before . $after;
                $extra = array();
                if (preg_match_all('/\.append\(\s*["\']([\w\-\[\]]+)["\']\s*,\s*["\']([^"\']{1,100})["\']\s*\)/', $code, $x, PREG_SET_ORDER)) {
                    foreach ($x as $pair) $extra[$pair[1]] = $pair[2];
                }
                if (preg_match_all('/["\'`&]([A-Za-z_][\w\-]{0,40})=([\w\-.]{1,60})(?=[&"\'`])/', $code, $x, PREG_SET_ORDER)) {
                    foreach ($x as $pair) $extra[$pair[1]] = $pair[2];
                }
                if (preg_match_all('/["\']?\b(action|act|cmd|cmd_id|command|do|op|task|mode|request|func)\b["\']?\s*:\s*["\']([\w\-.]{1,60})["\']/i', $code, $x, PREG_SET_ORDER)) {
                    foreach ($x as $pair) $extra[$pair[1]] = $pair[2];
                }
                $said = $target . ' ' . implode(' ', $extra);
                if (preg_match($other, $said)) continue;
                $score = preg_match($login, $said) ? 3 : (preg_match($login, $code) && stripos($code, 'passw') !== false ? 1 : 0);
                if (!$score) continue;
                $base = preg_match('#<base[^>]+href=["\']([^"\']+)#i', (string) $html, $b) ? Extractor::resolveUrl($pageUrl, $b[1]) : $pageUrl;
                $url = Scope::normalize(Extractor::resolveUrl($base, html_entity_decode($target)));
                $key = $url . '|' . json_encode($extra);
                if (!isset($found[$key]) || $found[$key]['score'] < $score) {
                    $found[$key] = array('url' => $url, 'extra' => $extra, 'json' => stripos($code, 'JSON.stringify') !== false ? true : (stripos($code, 'new FormData') !== false ? 'multipart' : false), 'score' => $score);
                }
            }
        }
        usort($found, function ($a, $b) { return $b['score'] - $a['score']; });
        return array_slice($found, 0, 3);
    }

    /** What a script sign-in answered, when it is a short message such as "Invalid username or password". */
    private static function refusal($body)
    {
        $data = json_decode((string) $body, true);
        $text = is_string($data) ? $data : '';
        if (is_array($data)) {
            foreach (array('message', 'error', 'detail', 'msg', 0) as $key) {
                if (isset($data[$key]) && is_string($data[$key])) {
                    $text = $data[$key];
                    break;
                }
            }
        } elseif ($data === null && strlen((string) $body) < 300) {
            $text = (string) $body;
        }
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
        return preg_match('/invalid|incorrect|wrong|not match|not found|no user|does ?n.t exist|fail|denied|error|inactive|blocked|verify/i', $text) ? mb_substr($text, 0, 150) : '';
    }

    private static function errorRank($e)
    {
        return preg_match('/HTTP 40[13]\b|still shows its sign-in page|sent the test account back/', $e->getMessage()) ? 2 : 1;
    }

    /** Last part of the path names a sign-in page: /login, /portal/login.php */
    public static function isLoginPath($path)
    {
        return (bool) preg_match('#/(log-?in|sign-?in|authenticate)(\.[a-z]+)?/?$#i', (string) $path);
    }

    /**
     * The start link opened as itself. A portal that is part of a public website
     * often sends visitors without a valid session to the public home page: that
     * is not the portal, even though the page opens without a sign-in form.
     */
    public static function isStartPage($project, $finalUrl)
    {
        $signedIn = self::get($project['id']) !== null || Extractor::cookieJar() !== null;
        if (($signedIn || Scope::isSection($project)) && Scope::hasPath($project)
            && !self::isLoginPath(parse_url($project['base_url'], PHP_URL_PATH)) && Scope::isHome($finalUrl)) {
            return false;
        }
        if (Scope::contains($project, $finalUrl)) return true;
        return $signedIn && Extractor::sameOrigin($project['base_url'], $finalUrl) && self::needsSignIn($project, $finalUrl);
    }

    /** Outside the folder of the start link, but only visible after the sign-in: a page of the portal. */
    public static function isPortalPage($project, $url)
    {
        return (bool) self::portalPages($project, array($url));
    }

    /**
     * The links that open only after the sign-in. Each address is tried once
     * without the session; the answer is kept for the session, per section
     * (/blogs/1 and /blogs/2 are alike).
     */
    public static function portalPages($project, $urls)
    {
        $id = (int) $project['id'];
        $session = self::get($id);
        if (!$session) return array();
        // The start page itself opens without the session (the app checks the sign-in
        // in the browser): public and portal pages look alike, so all belong to it.
        $path = (string) parse_url($project['base_url'], PHP_URL_PATH);
        $all = !empty($session['home']['publicStart']) && preg_match('#^/[^/]+$#', $path);
        $known = isset($session['gate']) ? $session['gate'] : array();
        $deadline = microtime(true) + 20;
        $out = array();
        foreach ($urls as $url) {
            $url = Scope::normalize($url);
            if (!Extractor::sameOrigin($project['base_url'], $url) || Scope::isHome($url)) continue;
            if ($all) {
                $out[] = $url;
                continue;
            }
            $path = strtolower((string) parse_url($url, PHP_URL_PATH));
            $key = preg_match('#^(/[^/.]+/)[^/]#', $path, $m) ? $m[1] : $path;
            if (!isset($known[$key])) {
                // Not enough time now: the link is found again on the next page.
                if (microtime(true) > $deadline || count($known) >= 300) continue;
                $known[$key] = self::needsSignIn($project, $url);
            }
            if ($known[$key]) $out[] = $url;
        }
        if (isset($_SESSION[self::KEY][$id]) && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::KEY][$id]['gate'] = $known;
        }
        return $out;
    }

    /** Without the session the page is refused, or answers with the sign-in or home page. */
    private static function needsSignIn($project, $url)
    {
        $jar = Extractor::cookieJar();
        Extractor::setCookieJar(null, null);
        try {
            $page = Extractor::fetchHtml($url, 6000);
        } catch (Exception $e) {
            return (bool) preg_match('/HTTP 40[13]\b/', $e->getMessage());
        } finally {
            Extractor::setCookieJar($jar, $jar === null ? null : Extractor::siteOf(parse_url($url, PHP_URL_HOST)));
        }
        $path = function ($u) { return rtrim((string) parse_url($u, PHP_URL_PATH), '/'); };
        if ($path($page['finalUrl']) !== $path($url)) {
            return Scope::isHome($page['finalUrl']) || self::looksLikeLogin($page['finalUrl'], $page['html']);
        }
        if (self::findLoginForm($page['html'], $page['finalUrl']) === null) return false;
        // A password form at the same address: the portal's sign-in page, or a public page
        // with a sign-in window in its header? The public one says the same when signed in.
        $session = self::get($project['id']);
        $cookies = $jar !== null ? $jar : ($session ? $session['cookies'] : null);
        if (!$cookies) return true;
        Extractor::setCookieJar($cookies, Extractor::siteOf(parse_url($url, PHP_URL_HOST)));
        try {
            $signedIn = Extractor::fetchHtml($url, 6000);
        } catch (Exception $e) {
            return false;
        } finally {
            Extractor::setCookieJar($jar, $jar === null ? null : Extractor::siteOf(parse_url($url, PHP_URL_HOST)));
        }
        $texts = function ($p) use ($url) {
            return array_column(Extractor::extract($p['html'], $url, $p['finalUrl'])['strings'], 'contentHash');
        };
        $private = $texts($signedIn);
        return $private && count(array_intersect($private, $texts($page))) < count($private) / 2;
    }

    /**
     * Extra page links of a signed-in portal that the HTML does not show as
     * <a href>: links in the page data and the menu inside the page's own
     * JavaScript files (apps that build their menu in the browser). Each script
     * file is read once per session; its links are cached.
     */
    public static function appLinks($project, $html, $finalUrl)
    {
        $id = (int) $project['id'];
        $links = array_merge(Extractor::scriptLinks($html, $finalUrl), Extractor::clickLinks($html, $finalUrl));
        $cache = $_SESSION[self::KEY][$id]['scripts'] ?? array();
        $deadline = microtime(true) + 20;
        $applied = self::apply($project);
        try {
            foreach (Extractor::scriptFiles($html, $finalUrl) as $file) {
                if (!isset($cache[$file])) {
                    if (microtime(true) > $deadline || count($cache) >= 300) continue;
                    try {
                        $js = Extractor::fetchHtml($file, 8000);
                        $cache[$file] = array_map(function ($u) {
                            return parse_url($u, PHP_URL_PATH);
                        }, Extractor::jsRouteLinks($js['html'], $finalUrl));
                    } catch (Exception $e) {
                        $cache[$file] = array();
                    }
                }
                foreach ($cache[$file] as $path) {
                    $links[] = Extractor::resolveUrl($finalUrl, $path);
                }
            }
        } finally {
            if ($applied) self::persist($project);
        }
        if (isset($_SESSION[self::KEY][$id]) && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::KEY][$id]['scripts'] = $cache;
        }
        return array_values(array_unique($links));
    }

    /** The portal start page still opens with the session (it has not expired). */
    public static function stillSignedIn($project)
    {
        if (!self::apply($project)) return false;
        try {
            $page = Extractor::fetchHtml($project['base_url'], max(EXTRACTION_TIMEOUT, 15000));
            return self::isStartPage($project, $page['finalUrl']) && !self::isSignInPage($project, $page);
        } catch (Exception $e) {
            return false;
        } finally {
            self::persist($project);
        }
    }

    /** The portal page must open inside the project section and without a sign-in form. */
    private static function verify($project)
    {
        try {
            $page = Extractor::fetchHtml($project['base_url'], max(EXTRACTION_TIMEOUT, 15000));
        } catch (Exception $e) {
            throw new Exception('Signed in, but the portal page could not be opened: ' . $e->getMessage());
        }
        if (!self::isStartPage($project, $page['finalUrl'])) {
            throw new Exception('Sign-in did not work: the portal sent the test account back to ' . $page['finalUrl']
                . ' instead of opening ' . $project['base_url'] . '. Check the test email (or username) and password, or use “Paste a session cookie”.');
        }
        if (self::isSignInPage($project, $page)) {
            throw new Exception('Sign-in did not work: the portal still shows its sign-in page (' . $page['finalUrl']
                . '). Check the test email and password, or use “Paste a session cookie”.');
        }
        $extraction = Extractor::extract($page['html'], $project['base_url'], $page['finalUrl']);
        return array('url' => $page['finalUrl'], 'title' => $extraction['title'] ?? '', 'texts' => (int) $extraction['stringCount'],
            'publicStart' => Scope::hasPath($project) && !self::needsSignIn($project, $project['base_url']));
    }

    /**
     * A signed-in fetch shows the sign-in page again. A password form alone does not
     * say so: portals have "change password" forms. Those pages look different (or
     * redirect) without the session; a sign-in page is the same.
     */
    public static function isSignInPage($project, $page)
    {
        if (!self::looksLikeLogin($page['finalUrl'], $page['html'])) return false;
        if (self::isLoginPath(parse_url($page['finalUrl'], PHP_URL_PATH))) return true;
        return !self::needsSignIn($project, $page['finalUrl']);
    }

    public static function looksLikeLogin($url, $html)
    {
        if (preg_match('#/(log-?in|sign-?in|auth(enticate)?|session/new|account/login)(/|\?|$|\.)#i', parse_url($url, PHP_URL_PATH) . (parse_url($url, PHP_URL_QUERY) ? '?' : ''))) {
            return true;
        }
        return self::findLoginForm($html, $url) !== null && !preg_match('/log-?out|sign-?out|\b(log|sign)[\s_]+(out|off)\b/i', $html);
    }

    /** First form with a password field: its action, method, hidden fields and the username field. */
    public static function findLoginForm($html, $pageUrl)
    {
        if (trim((string) $html) === '') {
            return null;
        }
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $forms = $xpath->query("//form[.//input[translate(@type,'PASSWORD','password')='password']]");
        if (!$forms->length) {
            return null;
        }
        $form = $forms->item(0);
        $base = $pageUrl;
        $baseTag = $xpath->query('//base[@href]')->item(0);
        if ($baseTag) {
            $base = Extractor::resolveUrl($pageUrl, $baseTag->getAttribute('href'));
        }
        $rawAction = $action = trim($form->getAttribute('action'));
        if (stripos($action, 'javascript:') === 0) $action = '';
        $action = $action === '' || $action === '#' ? preg_replace('/#.*$/', '', $pageUrl) : Extractor::resolveUrl($base, html_entity_decode($action));
        $fields = array();
        $userField = null;
        $passwordField = null;
        $textFields = array();
        foreach ($xpath->query('.//input[@name]|.//select[@name]|.//textarea[@name]', $form) as $el) {
            $name = $el->getAttribute('name');
            $tag = strtolower($el->nodeName);
            $type = strtolower($el->getAttribute('type') ?: 'text');
            if ($tag === 'select') {
                $selected = $xpath->query('.//option[@selected]', $el)->item(0) ?: $xpath->query('.//option', $el)->item(0);
                $fields[$name] = $selected ? ($selected->hasAttribute('value') ? $selected->getAttribute('value') : trim($selected->textContent)) : '';
                continue;
            }
            if ($tag === 'textarea') {
                $fields[$name] = $el->textContent;
                continue;
            }
            if ($type === 'password') {
                if ($passwordField === null) {
                    $passwordField = $name;
                } else {
                    $fields[$name] = ''; // e.g. the sign-up part of the same form: sent empty, like a browser
                }
                continue;
            }
            if (in_array($type, array('submit', 'button', 'image', 'reset', 'file'), true)) {
                continue;
            }
            if (in_array($type, array('checkbox', 'radio'), true)) {
                if ($el->hasAttribute('checked')) {
                    $fields[$name] = $el->hasAttribute('value') ? $el->getAttribute('value') : 'on';
                }
                continue;
            }
            $fields[$name] = $el->getAttribute('value');
            if ($type !== 'hidden' && $passwordField === null) {
                $hint = strtolower($name . ' ' . $el->getAttribute('id') . ' ' . $el->getAttribute('autocomplete') . ' ' . $el->getAttribute('placeholder') . ' ' . $type);
                $textFields[] = array('name' => $name, 'score' => preg_match('/username|email|e-mail|login|user|account|phone|mobile/', $hint) ? 2 : ($type === 'email' ? 2 : 1));
            }
        }
        if ($passwordField === null) {
            return null;
        }
        usort($textFields, function ($a, $b) {
            return $b['score'] - $a['score'];
        });
        if ($textFields) {
            $userField = $textFields[0]['name'];
        }
        // A named submit button is often checked by the server ("login=Log in").
        $submit = $xpath->query(".//button[@name and (not(@type) or translate(@type,'SUBMIT','submit')='submit')]|.//input[@name and translate(@type,'SUBMIT','submit')='submit']", $form)->item(0);
        if ($submit) {
            $fields[$submit->getAttribute('name')] = $submit->getAttribute('value');
        }
        return array(
            'action' => $action,
            'hasTarget' => !in_array($rawAction, array('', '#'), true) && stripos($rawAction, 'javascript:') !== 0,
            'method' => strtolower($form->getAttribute('method')) === 'get' ? 'get' : 'post',
            'fields' => $fields,
            'userField' => $userField,
            'passwordField' => $passwordField,
        );
    }

    private static function normalize($url)
    {
        $url = trim((string) $url);
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        if (!parse_url($url, PHP_URL_HOST)) {
            throw new Exception('Enter a valid sign-in page address.');
        }
        return $url;
    }

    /** The sign-in may be on another subdomain of the same site, never on another site. */
    private static function sameSite($project, $url)
    {
        $site = Extractor::siteOf(parse_url($project['base_url'], PHP_URL_HOST));
        if (Extractor::siteOf(parse_url($url, PHP_URL_HOST)) !== $site) {
            throw new Exception('The sign-in goes to ' . parse_url($url, PHP_URL_HOST) . ', which is not part of this website. '
                . 'For Google/Microsoft or another sign-in service, use “Paste a session cookie”.');
        }
        return $site;
    }
}
