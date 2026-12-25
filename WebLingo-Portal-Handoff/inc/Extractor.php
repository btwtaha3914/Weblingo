<?php

class Extractor
{
    private static $skipTags = array('script', 'style', 'noscript', 'template', 'svg', 'math', 'code', 'pre', 'iframe', 'textarea', 'select', 'canvas', 'video', 'audio', 'object', 'head');
    private static $inlineTags = array('a', 'abbr', 'b', 'bdi', 'bdo', 'cite', 'data', 'dfn', 'em', 'font', 'i', 'mark', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'label', 'del', 'ins');
    private static $atomTags = array('br', 'wbr', 'img', 'svg', 'code', 'kbd', 'samp', 'var', 'math', 'script', 'style', 'noscript', 'template', 'picture', 'input', 'canvas');
    private static $textAttributes = array('alt', 'title', 'placeholder', 'aria-label');
    private static $valueInputTypes = array('button', 'submit', 'reset');

    public static function validateUrl($rawUrl)
    {
        if (!is_string($rawUrl) || strlen($rawUrl) > 2048) {
            return array('valid' => false, 'error' => 'Please enter a valid website URL.');
        }
        $parts = parse_url(trim($rawUrl));
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return array('valid' => false, 'error' => 'Invalid URL format. Example: https://example.com');
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, array('http', 'https'), true)) {
            return array('valid' => false, 'error' => 'Only http:// and https:// URLs are permitted.');
        }
        if (!empty($parts['user']) || !empty($parts['pass'])) {
            return array('valid' => false, 'error' => 'URLs containing usernames or passwords are not permitted.');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || self::endsWith($host, '.localhost') || self::endsWith($host, '.local') || self::endsWith($host, '.internal')) {
            return array('valid' => false, 'error' => 'Access to internal hosts is blocked for security.');
        }

        $addresses = self::resolveHost($host);
        if (empty($addresses)) {
            return array('valid' => false, 'error' => "Unable to resolve website host '{$host}'. Check the address.");
        }
        $allowPrivateHosts = array();
        foreach (explode(',', EXTRACTION_ALLOWED_PRIVATE_HOSTS) as $allowed) {
            $allowed = strtolower(trim($allowed));
            if ($allowed !== '') {
                $allowPrivateHosts[] = $allowed;
            }
        }
        $hostWithPort = $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
        // An exact host (or host:port) in EXTRACTION_ALLOWED_PRIVATE_HOSTS is an
        // explicit opt-in, e.g. "127.0.0.1:8080" for local testing.
        $explicitlyAllowed = in_array($hostWithPort, $allowPrivateHosts, true) || in_array($host, $allowPrivateHosts, true);
        $allowPrivate = ALLOW_PRIVATE_IPS || $explicitlyAllowed;
        foreach ($addresses as $address) {
            if (self::isAlwaysBlockedAddress($address) && !$explicitlyAllowed) {
                return array('valid' => false, 'error' => "Access to internal host '{$host}' is blocked for security.");
            }
            if (self::isPrivateAddress($address) && !$allowPrivate) {
                return array('valid' => false, 'error' => "Private network host '{$host}' is blocked. Add its exact host to EXTRACTION_ALLOWED_PRIVATE_HOSTS to allow it.");
            }
        }
        return array('valid' => true, 'url' => $rawUrl, 'parsed' => $parts);
    }

    private static function endsWith($haystack, $needle)
    {
        return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
    }

    private static function resolveHost($host)
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return array($host);
        }
        $addresses = array();
        $ipv4 = @gethostbynamel($host);
        if (is_array($ipv4)) {
            $addresses = array_merge($addresses, $ipv4);
        }
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record['ipv6'])) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }
        }
        return array_values(array_unique($addresses));
    }

    private static function isAlwaysBlockedAddress($address)
    {
        $address = strtolower(trim($address, '[]'));
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = array_map('intval', explode('.', $address));
            $first = $parts[0];
            $second = $parts[1];
            return $first === 0 || $first === 127 || ($first === 169 && $second === 254) || $first >= 224;
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            if ($address === '::1' || $address === '::' || strpos($address, 'fe80:') === 0 || strpos($address, 'fc') === 0 || strpos($address, 'fd') === 0) {
                return true;
            }
            return !preg_match('/^[23]/i', $address);
        }
        return true;
    }

    private static function isPrivateAddress($address)
    {
        $address = trim($address, '[]');
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = array_map('intval', explode('.', $address));
            return $parts[0] === 10
                || ($parts[0] === 172 && $parts[1] >= 16 && $parts[1] <= 31)
                || ($parts[0] === 192 && $parts[1] === 168)
                || ($parts[0] === 100 && $parts[1] >= 64 && $parts[1] <= 127);
        }
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && preg_match('/^[fc]/i', $address);
    }

    /* ---------------------------------------------------------------------
     * Signed-in portal session (see PortalSession). Null = no cookies at all,
     * which is how every public scan works.
     * ------------------------------------------------------------------ */
    private static $jar = null;
    private static $jarSite = null;

    public static function setCookieJar($cookies, $site)
    {
        self::$jar = is_array($cookies) ? $cookies : null;
        self::$jarSite = $cookies === null ? null : strtolower((string) $site);
    }

    public static function cookieJar()
    {
        return self::$jar;
    }

    /** "portal.example.com" and "www.example.com" share the site "example.com". */
    public static function siteOf($host)
    {
        $host = strtolower(trim((string) $host, '[]'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }
        $labels = explode('.', preg_replace('/^www\./', '', $host));
        $n = count($labels);
        if ($n <= 2) {
            return implode('.', $labels);
        }
        // co.uk, com.pk, org.au …: keep three labels.
        $keep = (strlen($labels[$n - 2]) <= 3 && strlen($labels[$n - 1]) === 2) ? 3 : 2;
        return implode('.', array_slice($labels, -$keep));
    }

    private static function jarApplies($url)
    {
        return self::$jar !== null && self::siteOf(parse_url($url, PHP_URL_HOST)) === self::$jarSite;
    }

    /** Sends a form (POST) with the session cookies and follows the redirects with GET. */
    public static function submitForm($rawUrl, $fields, $referer = null, $timeoutMs = null, $asJson = false, $ajax = false)
    {
        $validation = self::validateUrl($rawUrl);
        if (!$validation['valid']) {
            throw new Exception($validation['error']);
        }
        $timeoutMs = $timeoutMs === null ? max(EXTRACTION_TIMEOUT, 15000) : (int) $timeoutMs;
        // Sign-in forms built with JavaScript (React, Next.js, Vue...) often post JSON instead.
        $body = $asJson === 'multipart' ? $fields : ($asJson ? json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : http_build_query($fields, '', '&'));
        $response = self::curlFetch($rawUrl, $timeoutMs, $body, $referer, $asJson === true, $ajax);
        if (!in_array($response['status'], array(301, 302, 303, 307, 308), true) || !$response['location']) {
            return array('html' => $response['body'], 'finalUrl' => $rawUrl, 'contentType' => $response['contentType']);
        }
        return self::fetchHtml(self::resolveUrl($rawUrl, $response['location']), $timeoutMs);
    }

    public static function fetchHtml($rawUrl, $timeoutMs = null)
    {
        $validation = self::validateUrl($rawUrl);
        if (!$validation['valid']) {
            throw new Exception($validation['error']);
        }
        $timeoutMs = $timeoutMs === null ? EXTRACTION_TIMEOUT : (int) $timeoutMs;
        $deadline = microtime(true) + ($timeoutMs / 1000);
        $currentUrl = $rawUrl;

        for ($hop = 0; $hop <= 5; $hop++) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new Exception('The website took too long to respond.');
            }
            $response = self::curlFetch($currentUrl, (int) max(1, $remaining * 1000));
            if (!in_array($response['status'], array(301, 302, 303, 307, 308), true)) {
                return array('html' => $response['body'], 'finalUrl' => $currentUrl, 'contentType' => $response['contentType']);
            }
            $location = $response['location'];
            if (!$location || $hop === 5) {
                throw new Exception('The page redirected too many times or returned an invalid redirect.');
            }
            $next = self::resolveUrl($currentUrl, $location);
            $valid = self::validateUrl($next);
            if (!$valid['valid']) {
                throw new Exception($valid['error']);
            }
            $currentUrl = $next;
        }
        throw new Exception('The page redirected too many times.');
    }

    private static function curlFetch($url, $timeoutMs, $postBody = null, $referer = null, $json = false, $ajax = false)
    {
        if (!function_exists('curl_init')) {
            throw new Exception('PHP cURL is required to extract websites. Enable the cURL extension in cPanel.');
        }
        $session = self::jarApplies($url);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, $timeoutMs);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, min(8000, $timeoutMs));
        curl_setopt($ch, CURLOPT_MAXFILESIZE, EXTRACTION_MAX_SIZE);
        $requestHeaders = array($json ? 'Accept: application/json, text/plain, */*' : 'Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.5', 'Accept-Language: en;q=0.9,*;q=0.5');
        if ($session) {
            // A signed-in portal session looks like a normal browser to the site.
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 WebLingo/1.0');
            if (self::$jar) {
                $pairs = array();
                foreach (self::$jar as $name => $value) {
                    $pairs[] = $name . '=' . $value;
                }
                $requestHeaders[] = 'Cookie: ' . implode('; ', $pairs);
            }
        } else {
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; WebLingoBot/1.0; +https://weblingo.app)');
        }
        if ($postBody !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postBody);
            if (!is_array($postBody)) { // an array is sent by cURL as multipart/form-data, like FormData in a browser
                $requestHeaders[] = $json ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded';
            }
            $parts = parse_url($url);
            $requestHeaders[] = 'Origin: ' . $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        }
        if ($ajax) {
            $requestHeaders[] = 'X-Requested-With: XMLHttpRequest';
        }
        if ($referer !== null) {
            $requestHeaders[] = 'Referer: ' . $referer;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $requestHeaders);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new Exception('Could not connect to the website' . ($error ? ' (' . $error . ')' : '') . '.');
        }
        $headers = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        if ($session && preg_match_all('/^Set-Cookie:\s*([^=;\s]+)=([^;\r\n]*)([^\r\n]*)\r?$/mi', $headers, $cookies, PREG_SET_ORDER)) {
            foreach ($cookies as $cookie) {
                $expired = preg_match('/;\s*max-age=(-?\d+)/i', $cookie[3], $age) ? (int) $age[1] <= 0
                    : (preg_match('/;\s*expires=([^;]+)/i', $cookie[3], $exp) && ($t = strtotime($exp[1])) !== false && $t < time());
                if ($expired || $cookie[2] === '' || $cookie[2] === 'deleted') {
                    unset(self::$jar[$cookie[1]]);
                } else {
                    self::$jar[$cookie[1]] = $cookie[2];
                }
            }
        }
        if (strlen($body) > EXTRACTION_MAX_SIZE) {
            throw new Exception('The page is too large to extract.');
        }
        $location = null;
        if (preg_match('/^Location:\s*(.+)$/mi', $headers, $match)) {
            $location = trim($match[1]);
        }
        if ($status >= 400) {
            // A JSON error from the site (e.g. "Invalid email or password") is shown with the code.
            $reason = '';
            if (strpos(strtolower($contentType), 'json') !== false) {
                $data = json_decode($body, true);
                foreach (array('message', 'error', 'detail', 'msg') as $key) {
                    if (is_array($data) && isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '') {
                        $reason = ': ' . mb_substr(trim(strip_tags($data[$key])), 0, 200);
                        break;
                    }
                }
            }
            throw new Exception('The website returned HTTP ' . $status . $reason . '.');
        }
        return array('status' => $status, 'body' => $body, 'location' => $location, 'contentType' => strtolower($contentType));
    }

    public static function resolveUrl($base, $relative)
    {
        if (preg_match('#^https?://#i', $relative)) {
            return $relative;
        }
        $parts = parse_url($base);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return $relative;
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (substr($relative, 0, 2) === '//') {
            return $parts['scheme'] . ':' . $relative;
        }
        if (substr($relative, 0, 1) === '/') {
            return $origin . $relative;
        }
        if (substr($relative, 0, 1) === '?') {
            return $origin . (isset($parts['path']) ? $parts['path'] : '/') . $relative;
        }
        $basePath = isset($parts['path']) ? $parts['path'] : '/';
        $dir = substr($basePath, 0, strrpos($basePath, '/') + 1);
        return $origin . $dir . $relative;
    }

    public static function projectPathScope($projectUrl)
    {
        $path = rtrim(parse_url($projectUrl, PHP_URL_PATH) ?? '/', '/');
        return pathinfo($path, PATHINFO_EXTENSION) === '' ? rawurldecode($path) : '';
    }

    /** Same website: scheme, host (www. ignored) and port. Used for signed-in portals. */
    public static function sameOrigin($a, $b)
    {
        $x = parse_url($a);
        $y = parse_url($b);
        if (empty($x['host']) || empty($y['host'])) return false;
        $host = function ($u) { return preg_replace('/^www\./i', '', strtolower($u['host'])); };
        $port = function ($u) { return $u['port'] ?? (strtolower($u['scheme'] ?? 'http') === 'https' ? 443 : 80); };
        return strtolower($x['scheme'] ?? '') === strtolower($y['scheme'] ?? '') && $host($x) === $host($y) && $port($x) === $port($y);
    }

    /**
     * Page links that apps (Next.js, Nuxt, React...) keep in their page data
     * instead of plain <a href>, e.g. a sidebar menu: "href":"/channels".
     */
    public static function scriptLinks($html, $finalUrl)
    {
        $links = array();
        if (preg_match_all('#\\\\?"(?:href|path|url|to)\\\\?"\s*:\s*\\\\?"(/[A-Za-z0-9][^"\\\\\s<>]{0,200})\\\\?"#', (string) $html, $m)) {
            foreach ($m[1] as $path) {
                $path = preg_replace('/[?#].*$/', '', $path);
                if (preg_match('#^/(_next|static|assets|api|__)|\.[a-z0-9]{2,5}$#i', $path)) continue;
                $links[self::resolveUrl($finalUrl, $path)] = true;
                if (count($links) >= 300) break;
            }
        }
        return array_keys($links);
    }

    /**
     * Page addresses in an app's JavaScript, e.g. a sidebar menu built in the
     * browser: {title:"Channels",url:"/channels"} or href:'/setup/channel'.
     */
    public static function jsRouteLinks($js, $finalUrl)
    {
        $links = array();
        if (preg_match_all('#(?<![A-Za-z0-9_$])["\']?(?:href|url|path|to|link|route|pathname)["\']?\s*:\s*(["\'`])(/[A-Za-z0-9][A-Za-z0-9_\-./\[\]]{0,150})\1#', (string) $js, $m)) {
            foreach ($m[2] as $path) {
                // Skip files, framework/API paths and route patterns with parameters.
                if (preg_match('#^/(_next|static|assets|api|__)|\.[a-z0-9]{2,5}$|[\[\]]|//#i', $path)) continue;
                $links[self::resolveUrl($finalUrl, $path)] = true;
                if (count($links) >= 300) break;
            }
        }
        return array_keys($links);
    }

    /** Menu buttons that open a page by script: onclick="location.href='my-bookings.php'" */
    public static function clickLinks($html, $finalUrl)
    {
        $links = array();
        if (preg_match_all('#(?:location(?:\.href)?\s*=|location\.(?:assign|replace)\s*\(|window\.open\s*\()\s*(?:["\']|&quot;|&\#0?39;)([A-Za-z0-9_./\-]+\.(?:php|html?|aspx?|jsp)|/[A-Za-z0-9][A-Za-z0-9_/\-]*)(?=["\'?]|&quot;|&\#0?39;)#i', (string) $html, $m)) {
            foreach ($m[1] as $path) {
                $links[self::resolveUrl($finalUrl, $path)] = true;
                if (count($links) >= 100) break;
            }
        }
        return array_keys($links);
    }

    /** The page's own script files (same website), e.g. /_next/static/chunks/*.js. */
    public static function scriptFiles($html, $finalUrl)
    {
        $files = array();
        if (preg_match_all('#<script[^>]+src=["\']([^"\']+\.js(?:\?[^"\']*)?)["\']#i', (string) $html, $m)) {
            foreach ($m[1] as $src) {
                $url = self::resolveUrl($finalUrl, html_entity_decode($src, ENT_QUOTES));
                if (self::sameOrigin($finalUrl, $url)) $files[$url] = true;
            }
        }
        // Next.js also lists the chunks of the page in its page data.
        if (preg_match_all('#(/_next/static/chunks/[A-Za-z0-9_\-./]+\.js)#', (string) $html, $m)) {
            foreach ($m[1] as $src) {
                $files[self::resolveUrl($finalUrl, $src)] = true;
            }
        }
        return array_slice(array_keys($files), 0, 80);
    }

    /** Keep a project started under a subdirectory within that section. */
    public static function inProjectScope($projectUrl, $pageUrl)
    {
        $project = parse_url($projectUrl);
        $page = parse_url($pageUrl);
        if (empty($project['host']) || empty($page['host'])) return false;
        $scope = self::projectPathScope($projectUrl);
        // A single HTML file and a homepage keep their existing crawl behavior.
        if ($scope === '') return true;
        $host = function ($url) {
            return preg_replace('/^www\./i', '', strtolower($url['host']));
        };
        if ($host($project) !== $host($page) || ($project['port'] ?? null) !== ($page['port'] ?? null)) return false;
        $segments = array();
        foreach (explode('/', rawurldecode($page['path'] ?? '/')) as $segment) {
            if ($segment === '..') array_pop($segments);
            elseif ($segment !== '' && $segment !== '.') $segments[] = $segment;
        }
        $path = '/' . implode('/', $segments);
        return $path === $scope || strpos($path, $scope . '/') === 0;
    }

    public static function extract($html, $pageUrl, $finalUrl = null)
    {
        $started = microtime(true);
        $finalUrl = $finalUrl === null ? $pageUrl : $finalUrl;
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $title = '';
        $titleNodes = $doc->getElementsByTagName('title');
        if ($titleNodes->length) {
            $title = Segments::normalize($titleNodes->item(0)->textContent);
        }
        $bodyNodes = $doc->getElementsByTagName('body');
        // libxml sometimes keeps HTML5 content in <head> when <body> was omitted.
        $head = $doc->getElementsByTagName('head')->item(0);
        if (!$bodyNodes->length && $head) {
            foreach ($head->childNodes as $node) {
                if (in_array($node->nodeName, array('header', 'main', 'nav', 'article', 'section', 'footer'), true)) {
                    $container = $doc->documentElement->appendChild($doc->createElement('body'));
                    while ($node) {
                        $next = $node->nextSibling;
                        $container->appendChild($node);
                        $node = $next;
                    }
                    break;
                }
            }
        }
        $body = $bodyNodes->length ? $bodyNodes->item(0) : $doc->documentElement;
        // Include hash navigation destinations even if only one tab starts visible.
        foreach ($doc->getElementsByTagName('a') as $link) {
            $href = $link->getAttribute('href');
            if (strlen($href) < 2 || $href[0] !== '#') continue;
            $target = $doc->getElementById(substr($href, 1));
            if ($target && $target->tagName === 'section') $target->removeAttribute('hidden');
        }

        $raw = array();
        if ($title !== '' && Segments::isMeaningful($title)) {
            $raw[] = array('skeleton' => Segments::escapeText($title), 'context' => 'title');
        }
        self::processContainer($body, $raw);
        self::collectAttributes($body, $raw);

        $byHash = array();
        $order = 0;
        foreach ($raw as $segment) {
            $skeleton = $segment['skeleton'];
            if ($skeleton === '' || strlen($skeleton) > 5000) {
                continue;
            }
            $plain = Segments::toPlainText($skeleton);
            if (!Segments::isMeaningful($plain)) {
                continue;
            }
            $contentHash = Auth::hashSourceText($skeleton);
            if (isset($byHash[$contentHash])) {
                $byHash[$contentHash]['occurrences']++;
                continue;
            }
            $byHash[$contentHash] = array(
                'contentHash' => $contentHash,
                'sourceText' => $skeleton,
                'wordCount' => Segments::wordCount($plain),
                'contextHint' => substr($segment['context'], 0, 100),
                'domSelector' => substr($segment['context'], 0, 100),
                'occurrenceIndex' => $order++,
                'occurrences' => 1,
            );
        }

        $links = array();
        foreach ($doc->getElementsByTagName('a') as $anchor) {
            $href = trim($anchor->getAttribute('href'));
            if ($href === '' || preg_match('/^(#|javascript:|mailto:|tel:)/i', $href)) {
                continue;
            }
            $url = self::resolveUrl($finalUrl, $href);
            $parts = parse_url($url);
            if (!$parts || empty($parts['host'])) {
                continue;
            }
            if (strtolower($parts['host']) !== strtolower(parse_url($finalUrl, PHP_URL_HOST))) {
                continue;
            }
            $path = isset($parts['path']) ? $parts['path'] : '/';
            if (preg_match('/\.(pdf|jpe?g|png|gif|webp|svg|zip|mp4|mp3|docx?|xlsx?|pptx?|css|js|xml|json)$/i', $path)) {
                continue;
            }
            $links[$parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path] = true;
        }

        $strings = array_values($byHash);
        $images = self::collectImages($body, $finalUrl);
        $switchers = self::detectSwitchers($html, $doc);
        $scriptCount = $doc->getElementsByTagName('script')->length;
        $likelyClientRendered = count($strings) < 8 && ($scriptCount >= 3 || self::hasAppRoot($doc));
        $totalOccurrences = 0;
        foreach ($strings as $string) {
            $totalOccurrences += $string['occurrences'];
        }

        return array(
            'url' => $pageUrl,
            'finalUrl' => $finalUrl,
            'title' => $title !== '' ? $title : 'Untitled page',
            'stringCount' => count($strings),
            'totalOccurrences' => $totalOccurrences,
            'strings' => $strings,
            'links' => array_keys($links),
            'images' => $images,
            'switchers' => $switchers,
            'durationMs' => (int) round((microtime(true) - $started) * 1000),
            'likelyClientRendered' => $likelyClientRendered,
        );
    }

    /**
     * Content images that may contain words (banners, graphics). Tiny images,
     * SVG icons and logos are left out: a translated logo is almost never wanted.
     */
    private static function collectImages($body, $pageUrl)
    {
        $out = array();
        foreach ($body->getElementsByTagName('img') as $img) {
            if (count($out) >= 60) {
                break;
            }
            $src = trim($img->getAttribute('src'));
            foreach (array('data-src', 'data-lazy-src', 'data-original') as $lazy) {
                if (($src === '' || strpos($src, 'data:') === 0) && trim($img->getAttribute($lazy)) !== '') {
                    $src = trim($img->getAttribute($lazy));
                }
            }
            if ($src === '' || strpos($src, 'data:') === 0) {
                continue;
            }
            $url = self::resolveUrl($pageUrl, $src);
            if (!preg_match('#^https?://#i', $url) || preg_match('/\.svg(\?|$)/i', $url)) {
                continue;
            }
            $w = (int) $img->getAttribute('width');
            $h = (int) $img->getAttribute('height');
            if (($w && $w < 120) || ($h && $h < 40)) {
                continue;
            }
            $hint = strtolower($img->getAttribute('class') . ' ' . $img->getAttribute('id') . ' ' . $img->getAttribute('alt') . ' ' . $src);
            $isLogo = strpos($hint, 'logo') !== false || strpos($hint, 'icon') !== false || strpos($hint, 'avatar') !== false;
            for ($p = $img->parentNode; $p && $p instanceof DOMElement; $p = $p->parentNode) {
                if (in_array(strtolower($p->nodeName), array('header', 'nav'), true) && ($w === 0 || $w < 300)) {
                    $isLogo = true;
                    break;
                }
            }
            $out[$url] = array(
                'url' => substr($url, 0, 1000),
                'alt' => substr(Segments::normalize($img->getAttribute('alt')), 0, 255),
                'width' => $w,
                'height' => $h,
                'isLogo' => $isLogo,
            );
        }
        return array_values($out);
    }

    /** Recognises language switchers a website already has. */
    public static function detectSwitchers($html, $doc = null)
    {
        if (!$doc && trim($html) !== '') {
            $doc = new DOMDocument();
            @$doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        }
        if ($doc) {
            // Prefer the smallest real menu over an outer wrapper or plugin guess.
            $xpath = new DOMXPath($doc);
            $groups = array();
            $choices = $xpath->query('//*[self::button or self::a or self::li or self::option or @role="menuitem" or @role="option"]');
            foreach ($choices as $choice) {
                $code = '';
                foreach (array('data-weblingo-lang', 'data-lang', 'data-language', 'data-gt-lang', 'hreflang', 'lang', 'value') as $attr) {
                    if ($attr === 'value') {
                        if ($choice->nodeName !== 'option') continue;
                        $select = $choice->parentNode;
                        if (!preg_match('/lang|locale|translat/i', $select->getAttribute('name') . ' ' . $select->getAttribute('id') . ' ' . $select->getAttribute('class') . ' ' . $select->getAttribute('aria-label'))) continue;
                    }
                    $value = strtolower(trim($choice->getAttribute($attr)));
                    if (preg_match('/^[a-z]{2,3}([-_][a-z]{2,4})?$/D', $value)) {
                        $code = $value;
                        break;
                    }
                }
                if (!$code) continue;
                $el = $choice->parentNode;
                for ($depth = 0; $depth < 5 && $el instanceof DOMElement; $depth++, $el = $el->parentNode) {
                    if (in_array($el->nodeName, array('body','html','header','main','footer'), true)) break;
                    $selector = '';
                    $id = $el->getAttribute('id');
                    if (preg_match('/^[a-zA-Z_][\w-]*$/D', $id) && $xpath->query("//*[@id='$id']")->length === 1) {
                        $selector = '#' . $id;
                    } else {
                        foreach (preg_split('/\s+/', trim($el->getAttribute('class'))) as $class) {
                            if (preg_match('/^[a-zA-Z_][\w-]*$/D', $class) && preg_match('/lang|translat|locale|switcher/i', $class)) {
                                $selector = '.' . $class;
                                break;
                            }
                        }
                    }
                    if (!$selector) continue;
                    $groups[$selector][$code] = true;
                    if (count($groups[$selector]) >= 2) {
                        return array(array('name' => 'Template language menu', 'selector' => $selector));
                    }
                }
            }
            if ($xpath->query('//*[@data-weblingo-trigger]')->length) {
                return array(array('name' => 'Template flag button', 'selector' => '[data-weblingo-trigger]'));
            }
        }
        $lower = strtolower((string) $html);
        $known = array(
            array('GTranslate', array('gtranslate', 'gt_switcher', 'gt-current-lang'), '.gtranslate_wrapper, .gt_switcher, #gtranslate_wrapper'),
            array('Google Translate', array('google_translate_element', 'translate.google.com/translate_a/element.js', 'goog-te-combo'), '#google_translate_element'),
            array('WPML', array('wpml-ls'), '.wpml-ls'),
            array('Polylang', array('pll-switcher', 'lang-item lang-item-', 'pll_'), '.lang-item'),
            array('TranslatePress', array('trp-language-switcher', 'trp-ls-'), '.trp-language-switcher'),
            array('Weglot', array('weglot'), '.weglot-container, .wg-drop'),
            array('ConveyThis', array('conveythis'), '#conveythis-wrapper'),
            array('Elementor/WooCommerce currency-language widget', array('wcml-cs', 'woocommerce-multilingual'), '.wcml-dropdown'),
        );
        $found = array();
        foreach ($known as $entry) {
            foreach ($entry[1] as $needle) {
                if (strpos($lower, $needle) !== false) {
                    foreach (explode(', ', $entry[2]) as $candidate) {
                        $token = substr($candidate, 1);
                        $query = $candidate[0] === '#' ? "//*[@id='$token']" : "//*[contains(concat(' ',normalize-space(@class),' '),' $token ')]";
                        if ($doc && $xpath->query($query)->length) {
                            $found[] = array('name' => $entry[0], 'selector' => $candidate);
                            break;
                        }
                    }
                    break;
                }
            }
        }
        if (empty($found) && $doc) {
            // Generic: an element whose id/class mentions language, or a <select>
            // whose options are languages, or several hreflang links.
            $xpath = new DOMXPath($doc);
            $generic = $xpath->query("//*[contains(translate(@class,'LANGUETR','languetr'),'lang') or contains(translate(@id,'LANGUETR','languetr'),'lang') or contains(translate(@class,'TRANSLATE','translate'),'translat') or contains(translate(@id,'TRANSLATE','translate'),'translat')]");
            foreach ($generic as $el) {
                $tag = strtolower($el->nodeName);
                if (in_array($tag, array('html', 'body', 'i', 'svg', 'img', 'path', 'span', 'script', 'style', 'link', 'meta'), true)) {
                    continue;
                }
                // A switcher offers a choice: a <select>, or at least two links/buttons/options.
                $choices = $tag === 'select' ? 2 : $xpath->query('.//a|.//button|.//option|.//select', $el)->length;
                if ($choices < 2) {
                    continue;
                }
                $id = $el->getAttribute('id');
                $selector = '';
                if ($id !== '' && preg_match('/lang|translat/i', $id) && preg_match('/^[A-Za-z_][\w-]*$/', $id)) {
                    $selector = '#' . $id;
                } else {
                    foreach (preg_split('/\s+/', trim($el->getAttribute('class'))) as $cls) {
                        if (preg_match('/lang|translat/i', $cls) && preg_match('/^[A-Za-z_][\w-]*$/', $cls) && !preg_match('/^(bi|fa|icon)[-_]/i', $cls)) {
                            $selector = '.' . $cls;
                            break;
                        }
                    }
                }
                if ($selector === '') {
                    continue;
                }
                $found[] = array('name' => 'Language switcher in the template', 'selector' => $selector);
                break;
            }
            $hreflang = $xpath->query('//a[@hreflang]')->length;
            if (empty($found) && $hreflang >= 2) {
                $found[] = array('name' => 'Language links (hreflang)', 'selector' => 'a[hreflang]');
            }
        }
        if (!$found && $doc) {
            foreach ($xpath->query('//button[@id or @class]') as $button) {
                $id = $button->getAttribute('id');
                $classes = $button->getAttribute('class');
                $label = $button->getAttribute('aria-label') . ' ' . $button->getAttribute('title');
                if (!preg_match('/language|lang[-_]?btn|lang[-_]?switch|select[-_]?lang|change[-_]?lang/i', "$id $classes $label")) continue;
                if ($button->hasAttribute('data-lang') || $button->hasAttribute('data-weblingo-lang')) continue;
                if (preg_match('/^[a-zA-Z_][\w-]*$/D', $id)) {
                    $found[] = array('name' => 'Language button', 'selector' => '#' . $id);
                } elseif (preg_match('/(?:^|\s)([a-z_][\w-]*lang[\w-]*|lang[\w-]*)(?:\s|$)/i', $classes, $m)) {
                    $found[] = array('name' => 'Language button', 'selector' => '.' . $m[1]);
                }
                if ($found) break;
            }
        }
        return $found;
    }

    /** Page URLs listed in /sitemap.xml (and sitemaps named in robots.txt), same host only. */
    public static function sitemapUrls($baseUrl, $limit = 300)
    {
        $parts = parse_url($baseUrl);
        if (!$parts || empty($parts['host'])) {
            return array();
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $queue = array($origin . '/sitemap.xml', $origin . '/sitemap_index.xml');
        try {
            $robots = self::fetchHtml($origin . '/robots.txt', 4000);
            if (preg_match_all('/^\s*sitemap:\s*(\S+)/im', $robots['html'], $m)) {
                $queue = array_merge($m[1], $queue);
            }
        } catch (Throwable $e) {
            // no robots.txt
        }
        $seen = array();
        $pages = array();
        $fetched = 0;
        while ($queue && $fetched < 6 && count($pages) < $limit) {
            $url = array_shift($queue);
            if (isset($seen[$url]) || strtolower((string) parse_url($url, PHP_URL_HOST)) !== strtolower($parts['host'])) {
                continue;
            }
            $seen[$url] = true;
            $fetched++;
            try {
                $xml = self::fetchHtml($url, 5000);
            } catch (Throwable $e) {
                continue;
            }
            if (!preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $xml['html'], $m)) {
                continue;
            }
            $isIndex = stripos($xml['html'], '<sitemapindex') !== false;
            foreach ($m[1] as $loc) {
                $loc = html_entity_decode($loc, ENT_QUOTES | ENT_XML1, 'UTF-8');
                if ($isIndex) {
                    $queue[] = $loc;
                } elseif (strtolower((string) parse_url($loc, PHP_URL_HOST)) === strtolower($parts['host'])
                    && !preg_match('/\.(pdf|jpe?g|png|gif|webp|svg|zip|mp4|mp3|docx?|xlsx?)$/i', (string) parse_url($loc, PHP_URL_PATH))) {
                    $pages[$loc] = true;
                    if (count($pages) >= $limit) {
                        break;
                    }
                }
            }
        }
        return array_keys($pages);
    }

    private static function hasAppRoot($doc)
    {
        foreach (array('root', 'app', '__next') as $id) {
            if ($doc->getElementById($id)) {
                return true;
            }
        }
        return false;
    }

    private static function processContainer($container, &$out)
    {
        $run = array();
        foreach ($container->childNodes as $child) {
            $kind = self::classify($child);
            if ($kind === 'text' || $kind === 'inline' || $kind === 'atom') {
                $run[] = $child;
            } elseif ($kind !== 'ignore') {
                self::flushRun($run, $container, $out);
                $run = array();
                if ($kind === 'block' && $child instanceof DOMElement) {
                    self::processContainer($child, $out);
                }
            }
        }
        self::flushRun($run, $container, $out);
    }

    private static function flushRun($run, $container, &$out)
    {
        if (empty($run)) {
            return;
        }
        $significant = array();
        $hasText = false;
        foreach ($run as $node) {
            if ($node->nodeType === XML_TEXT_NODE && trim($node->nodeValue) === '') {
                continue;
            }
            $significant[] = $node;
            if ($node->nodeType === XML_TEXT_NODE) {
                $hasText = true;
            }
        }
        if (empty($significant)) {
            return;
        }
        if (!$hasText) {
            foreach ($significant as $node) {
                if (self::classify($node) === 'inline' && $node instanceof DOMElement) {
                    self::processContainer($node, $out);
                }
            }
            return;
        }
        $counter = 0;
        $skeleton = Segments::normalize(self::buildSkeleton($run, $counter));
        if ($skeleton === '' || !Segments::isMeaningful(Segments::toPlainText($skeleton))) {
            return;
        }
        $out[] = array('skeleton' => $skeleton, 'context' => strtolower($container->tagName ?: 'text'));
    }

    private static function classify($node)
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return 'text';
        }
        if ($node->nodeType !== XML_ELEMENT_NODE || !($node instanceof DOMElement)) {
            return 'ignore';
        }
        $tag = strtolower($node->tagName);
        if (in_array($tag, self::$inlineTags, true) && self::isExcluded($node)) {
            return 'atom';
        }
        if (in_array($tag, self::$atomTags, true)) {
            return 'atom';
        }
        if (self::isExcluded($node)) {
            return 'skip';
        }
        if (in_array($tag, self::$inlineTags, true) && self::isInlineOnly($node)) {
            return 'inline';
        }
        return 'block';
    }

    private static function isInlineOnly($element)
    {
        foreach ($element->childNodes as $child) {
            $kind = self::classify($child);
            if ($kind === 'block' || $kind === 'skip') {
                return false;
            }
        }
        return true;
    }

    private static function buildSkeleton($nodes, &$counter)
    {
        $out = '';
        foreach ($nodes as $node) {
            $kind = self::classify($node);
            if ($kind === 'text') {
                $out .= Segments::escapeText($node->nodeValue);
            } elseif ($kind === 'atom') {
                $counter++;
                $out .= '<g' . $counter . '></g' . $counter . '>';
            } elseif ($kind === 'inline' && $node instanceof DOMElement) {
                $counter++;
                $key = $counter;
                $out .= '<g' . $key . '>' . self::buildSkeleton($node->childNodes, $counter) . '</g' . $key . '>';
            }
        }
        return $out;
    }

    private static function isExcluded($element)
    {
        $tag = strtolower($element->tagName);
        if (in_array($tag, self::$skipTags, true)) {
            return true;
        }
        if ($element->hasAttribute('hidden') || $element->hasAttribute('data-no-translate')) {
            return true;
        }
        if (strtolower($element->getAttribute('translate')) === 'no') {
            return true;
        }
        if (preg_match('/(^|\s)notranslate(\s|$)/', $element->getAttribute('class'))) {
            return true;
        }
        if ($tag === 'input' && strtolower($element->getAttribute('type')) === 'hidden') {
            return true;
        }
        $style = strtolower(preg_replace('/\s+/', '', $element->getAttribute('style')));
        if (strpos($style, 'display:none') !== false || strpos($style, 'visibility:hidden') !== false) {
            return true;
        }
        return false;
    }

    private static function isNoTranslate($element)
    {
        return $element->hasAttribute('data-no-translate')
            || strtolower($element->getAttribute('translate')) === 'no'
            || preg_match('/(^|\s)notranslate(\s|$)/', $element->getAttribute('class')) === 1;
    }

    private static function collectAttributes($root, &$out)
    {
        foreach ($root->childNodes as $child) {
            if (!($child instanceof DOMElement)) {
                continue;
            }
            $tag = strtolower($child->tagName);
            $excluded = self::isExcluded($child);
            if (!$excluded || (!in_array($tag, self::$skipTags, true) && ($tag === 'img' || $tag === 'input') && !self::isNoTranslate($child))) {
                foreach (self::$textAttributes as $attribute) {
                    $value = $child->getAttribute($attribute);
                    if ($value !== '') {
                        self::pushAttribute($out, $value, $tag . '@' . $attribute);
                    }
                }
                if ($tag === 'input' && in_array(strtolower($child->getAttribute('type')), self::$valueInputTypes, true)) {
                    $value = $child->getAttribute('value');
                    if ($value !== '') {
                        self::pushAttribute($out, $value, 'input@value');
                    }
                }
            }
            if (!$excluded) {
                self::collectAttributes($child, $out);
            }
        }
    }

    private static function pushAttribute(&$out, $value, $context)
    {
        $skeleton = Segments::normalize(Segments::escapeText($value));
        if ($skeleton !== '') {
            $out[] = array('skeleton' => $skeleton, 'context' => $context);
        }
    }
}
