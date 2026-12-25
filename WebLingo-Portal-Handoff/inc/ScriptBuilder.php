<?php

/**
 * Per-website widget settings and the three generated scripts:
 *  - loader:     one <script> tag for the site header / WordPress (live data)
 *  - console:    paste into the browser DevTools console on the live site to
 *                test before installing (embedded data, nothing is saved)
 *  - standalone: a downloadable .js file with all translations built in
 */
class ScriptBuilder
{
    const POSITIONS = 'top-left,top-center,top-right,middle-left,middle-right,bottom-left,bottom-center,bottom-right';

    public static function defaults()
    {
        return array(
            'mode' => 'floating',
            'position' => 'bottom-right',
            'mobilePosition' => '',
            'offsetX' => 20,
            'offsetY' => 20,
            'selector' => '#weblingo-switcher',
            'insert' => 'append',
            'style' => 'pill',
            'accent' => '#2563eb',
            'theme' => 'auto',
            'defaultLanguage' => '',
            // mode "external": no WebLingo button; the site's own switcher
            // (this selector) is connected to WebLingo instead.
            'externalSelector' => '',
            'englishFlag' => 'gb',
            'onDeviceOnly' => false,
            // Set by "Mark as done" in the tool. The widget ignores it.
            'completed' => false,
            // Pages to scan: '' (not chosen), 'site' or 'section'. The widget ignores it.
            'scanScope' => '',
        );
    }

    public static function normalizeSettings($input, $base = null)
    {
        $s = is_array($base) ? array_merge(self::defaults(), $base) : self::defaults();
        if (!is_array($input)) {
            return $s;
        }
        $positions = explode(',', self::POSITIONS);
        $pick = function ($key, $allowed, $label) use ($input, &$s) {
            if (!array_key_exists($key, $input) || $input[$key] === null) {
                return;
            }
            if (!in_array($input[$key], $allowed, true)) {
                throw new Exception('Invalid ' . $label . ' "' . substr((string) $input[$key], 0, 40) . '". Use one of: ' . implode(', ', array_filter($allowed)) . '.');
            }
            $s[$key] = $input[$key];
        };
        $pick('mode', array('floating', 'inline', 'external'), 'placement');
        $pick('onDeviceOnly', array(false, true), 'browser-only mode');
        $pick('completed', array(false, true), 'done flag');
        $pick('scanScope', array('', 'site', 'section'), 'scan choice');
        $pick('englishFlag', array('gb', 'us'), 'English flag');
        $pick('position', $positions, 'position');
        $pick('mobilePosition', array_merge(array(''), $positions), 'phone position');
        $pick('insert', array('append', 'prepend', 'before', 'after'), 'insert option');
        $pick('style', array('pill', 'compact', 'icon'), 'button style');
        $pick('theme', array('auto', 'light', 'dark'), 'theme');
        foreach (array('offsetX', 'offsetY') as $key) {
            if (isset($input[$key]) && is_numeric($input[$key])) {
                $s[$key] = max(0, min(2000, (int) $input[$key]));
            }
        }
        if (isset($input['selector'])) {
            $selector = trim((string) $input['selector']);
            // A CSS selector, not markup: refuse anything that could break out of a JS string or tag.
            if (strlen($selector) > 200 || preg_match('/[<>{};\\\\]|\/\*/', $selector)) {
                throw new Exception('The placement selector contains characters that are not allowed.');
            }
            $s['selector'] = $selector !== '' ? $selector : '#weblingo-switcher';
        }
        if (isset($input['externalSelector'])) {
            $external = trim((string) $input['externalSelector']);
            if (strlen($external) > 300 || preg_match('/[<>{};\\\\]|\/\*/', $external)) {
                throw new Exception('The switcher selector contains characters that are not allowed.');
            }
            $s['externalSelector'] = $external;
        }
        if (isset($input['accent'])) {
            if (!preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', (string) $input['accent'])) {
                throw new Exception('Accent colour must look like #2563eb.');
            }
            $s['accent'] = strtolower($input['accent']);
        }
        if (array_key_exists('defaultLanguage', $input)) {
            $lang = strtolower(trim((string) $input['defaultLanguage']));
            $s['defaultLanguage'] = preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $lang) ? $lang : '';
        }
        return $s;
    }

    public static function settingsFor($project)
    {
        $raw = isset($project['widget_settings']) ? $project['widget_settings'] : null;
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        try {
            return self::normalizeSettings(is_array($decoded) ? $decoded : array());
        } catch (Throwable $e) {
            // Never let a bad stored value break the widget on a live website.
            return self::defaults();
        }
    }

    public static function saveSettings($projectId, $input)
    {
        $project = Repository::project($projectId);
        if (!$project) {
            throw new Exception('Website not found.');
        }
        $settings = self::normalizeSettings($input, self::settingsFor($project));
        Database::execute(
            'UPDATE projects SET widget_settings = ?, updated_at = NOW() WHERE id = ?',
            array(json_encode($settings, JSON_UNESCAPED_SLASHES), (int) $projectId)
        );
        return $settings;
    }

    /** Public base address of this tool (where widget.js lives). */
    public static function toolBase()
    {
        if (APP_URL !== '') {
            return APP_URL;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
        return ($https ? 'https' : 'http') . '://' . $host . base_url();
    }

    public static function loaderTag($project)
    {
        return '<!-- WebLingo language switcher: ' . self::safeComment($project['name']) . " -->\n"
            . '<script src="' . h(self::toolBase() . '/widget.js') . '" data-project-key="' . h($project['api_key']) . '" defer></script>';
    }

    public static function wordpressSnippet($project)
    {
        $tag = self::loaderTag($project);
        return "<?php\n"
            . "// WebLingo language switcher for " . self::safeComment($project['name']) . "\n"
            . "// Add to your child theme's functions.php, or use a plugin such as\n"
            . "// \"WPCode\" / \"Insert Headers and Footers\" and paste only the <script> tag.\n"
            . "add_action('wp_head', function () {\n"
            . "    ?>\n" . $tag . "\n    <?php\n"
            . "});\n";
    }

    private static function safeComment($text)
    {
        return str_replace(array('-->', '*/', '?>', "\n", "\r"), '', (string) $text);
    }

    /** Embedded data for the standalone file / console test. */
    public static function presetData($project, $languages = null)
    {
        $config = Repository::widgetConfig($project);
        if ($config['widget']['onDeviceOnly']) {
            // Portal text is read and translated in the signed-in browser.
            $config['images'] = array();
            foreach ($config['languages'] as $i => $language) {
                $config['languages'][$i]['flag'] = Languages::flagDataUri($language['code'], $config['widget']['englishFlag']);
            }
            return array('config' => $config, 'dictionaries' => array());
        }
        // Inline flags: these scripts must work without the tool server.
        foreach ($config['languages'] as $i => $language) {
            $config['languages'][$i]['flag'] = Languages::flagDataUri($language['code'], $config['widget']['englishFlag']);
        }
        $dictionaries = array();
        foreach ($config['languages'] as $language) {
            if ($language['code'] === $project['source_language']) {
                continue;
            }
            if ($languages !== null && !in_array($language['code'], $languages, true)) {
                continue;
            }
            $dict = Repository::widgetDictionary($project, $language['code']);
            unset($dict['ok']);
            $dictionaries[$language['code']] = $dict;
        }
        if ($languages !== null) {
            $config['languages'] = array_values(array_filter($config['languages'], function ($l) use ($dictionaries, $project) {
                return $l['code'] === $project['source_language'] || isset($dictionaries[$l['code']]);
            }));
        }
        return array('config' => $config, 'dictionaries' => $dictionaries);
    }

    private static function widgetSource()
    {
        $source = file_get_contents(__DIR__ . '/../widget.js');
        if ($source === false) {
            throw new Exception('widget.js is missing on the server.');
        }
        return $source;
    }

    private static function jsonForScript($data)
    {
        // JSON_HEX_TAG keeps "</script>" in translations from ending an inline script.
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** The portal's file must not replace the public website's file: weblingo-example.com-portal.js */
    public static function fileName($project)
    {
        $clean = function ($s) { return trim(preg_replace('/[^a-z0-9.-]+/', '-', strtolower($s)), '-'); };
        $name = $clean((string) parse_url($project['base_url'], PHP_URL_HOST)) ?: 'site';
        $part = Scope::isSection($project) ? $clean(Scope::folder($project) ?: (string) parse_url($project['base_url'], PHP_URL_PATH)) : '';
        return 'weblingo-' . $name . ($part !== '' ? '-' . preg_replace('/\.[a-z0-9]+$/', '', $part) : '') . '.js';
    }

    public static function standalone($project)
    {
        $data = self::presetData($project);
        $preset = array(
            'key' => $project['api_key'],
            // Used only to translate text the file has no translation for;
            // without the server the file still works with what it contains.
            'api' => self::toolBase(),
            'config' => $data['config'],
            'dictionaries' => $data['dictionaries'],
            'options' => array('reportMissing' => false),
        );
        $languages = array_column(array_slice($data['config']['languages'], 1), 'code');
        $header = "/*! WebLingo standalone translation file\n"
            . " * Website:   " . self::safeComment($project['name']) . ' (' . self::safeComment($project['base_url']) . ")\n"
            . " * Languages: " . implode(', ', $languages) . "\n"
            . " * Generated: " . gmdate('Y-m-d H:i') . " UTC\n"
            . " * Works without the WebLingo server: upload it to the site and add\n"
            . " *   <script src=\"/path/to/this-file.js\" defer></script>\n"
            . " * Re-download it after changing translations or the button settings.\n"
            . " */\n";
        $content = $header . 'window.WEBLINGO_PRESET = ' . self::jsonForScript($preset) . ";\n" . self::widgetSource();
        self::record($project, 'standalone', $languages, $content, true);
        return $content;
    }

    public static function consoleScript($project)
    {
        $data = self::presetData($project);
        $preset = array(
            'key' => $project['api_key'],
            'api' => self::toolBase(),
            'test' => true,
            'config' => $data['config'],
            'dictionaries' => $data['dictionaries'],
            'options' => array('reportMissing' => false),
        );
        $languages = array_column(array_slice($data['config']['languages'], 1), 'code');
        $content = "/* WebLingo console test for " . self::safeComment($project['name']) . "\n"
            . " * 1. Open " . self::safeComment($project['base_url']) . " in Chrome/Edge/Firefox.\n"
            . " * 2. Press F12 (or Ctrl+Shift+I), open the Console tab.\n"
            . " * 3. Paste everything and press Enter. Reload the page to undo.\n"
            . " * Nothing is installed or saved on the website. */\n"
            . "(function(){\n"
            . "if (window.WebLingo && window.WebLingo.remove) { try { window.WebLingo.remove(); } catch (e) {} }\n"
            . "window.__weblingoLoaded = false;\n"
            . "window.WEBLINGO_PRESET = " . self::jsonForScript($preset) . ";\n"
            . self::widgetSource() . "\n"
            . "})();\n";
        self::record($project, 'console', $languages, $content, false);
        return $content;
    }

    /** Short console snippet that loads the live script (needs the site to allow external scripts). */
    public static function consoleLoader($project)
    {
        $src = json_encode(self::toolBase() . '/widget.js', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
        $key = json_encode($project['api_key'], JSON_HEX_TAG);
        return "(function(){if(window.WebLingo&&window.WebLingo.remove){window.WebLingo.remove();}window.__weblingoLoaded=false;"
            . "var s=document.createElement('script');s.src=" . $src . ";s.setAttribute('data-project-key'," . $key . ");"
            . "s.onerror=function(){console.error('[WebLingo] Could not load widget.js (blocked by the site? use the full console test).');};"
            . "document.head.appendChild(s);})();";
    }

    private static function record($project, $kind, $languages, $content, $storeContent)
    {
        try {
            Database::execute(
                'INSERT INTO script_builds (project_id, kind, version, languages, size_bytes, content, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
                array((int) $project['id'], $kind, substr(hash('sha256', $content), 0, 16), json_encode(array_values($languages)), strlen($content), $storeContent ? $content : null)
            );
            // Keep the 20 most recent builds per site and kind.
            Database::execute(
                'DELETE FROM script_builds WHERE project_id = ? AND kind = ? AND id NOT IN (
                    SELECT id FROM (SELECT id FROM script_builds WHERE project_id = ? AND kind = ? ORDER BY id DESC LIMIT 20) keep)',
                array((int) $project['id'], $kind, (int) $project['id'], $kind)
            );
        } catch (Throwable $e) {
            error_log('[weblingo] could not record script build: ' . $e->getMessage());
        }
    }

    public static function builds($projectId)
    {
        return Database::all(
            'SELECT id, kind, version, languages, size_bytes, created_at FROM script_builds WHERE project_id = ? ORDER BY id DESC LIMIT 15',
            array((int) $projectId)
        );
    }

    /** Fetches the live site and reports whether the loader is installed. */
    public static function checkInstall($project, $url = null)
    {
        $target = $url ? $url : $project['base_url'];
        $fetched = Extractor::fetchHtml($target);
        $html = $fetched['html'];
        $hasKey = (bool) preg_match('~<script\b[^>]*\bdata-project-(?:key|id)\s*=\s*["\']' . preg_quote($project['api_key'], '~') . '["\']~i', $html);
        $hasWidget = (bool) preg_match('#<script[^>]+widget\.js#i', $html);
        $hasStandalone = strpos($html, 'WEBLINGO_PRESET') !== false;
        $standaloneUrl = null;
        $standaloneError = null;
        $linked = false;
        // Check generated standalone files as well as inline and live loaders.
        // The page may also carry the file of the website's other project: prefer this project's name.
        if (preg_match('~<script\b[^>]*\bsrc\s*=\s*["\']([^"\']*?\b' . preg_quote(self::fileName($project), '~') . '(?:\?[^"\']*)?)["\']~i', $html, $match)
            || preg_match('~<script\b[^>]*\bsrc\s*=\s*["\']([^"\']*?\bweblingo(?:-[\w.-]+)?\.js(?:\?[^"\']*)?)["\']~i', $html, $match)) {
            $standaloneUrl = Extractor::resolveUrl($fetched['finalUrl'], preg_replace('~^\./~', '', html_entity_decode($match[1], ENT_QUOTES, 'UTF-8')));
            try {
                $file = Extractor::fetchHtml($standaloneUrl);
                $linked = strpos($file['html'], 'WEBLINGO_PRESET') !== false && strpos($file['html'], $project['api_key']) !== false;
                if (!$linked) $standaloneError = 'This file is not a standalone download for the selected website.';
            } catch (Throwable $e) {
                $standaloneError = $e->getMessage();
            }
        }
        $hasPlaceholder = strpos($html, 'weblingo-switcher') !== false;
        $settings = self::settingsFor($project);
        $selectorFound = null;
        if ($settings['mode'] === 'inline') {
            $selectorFound = self::selectorProbablyPresent($html, $settings['selector']);
        }
        return array(
            'url' => $fetched['finalUrl'],
            'installed' => $hasKey || $linked,
            'standaloneUrl' => $standaloneUrl,
            'standaloneError' => $standaloneError,
            'widgetScriptFound' => $hasWidget,
            'standaloneInline' => $hasStandalone,
            'placeholderFound' => $hasPlaceholder,
            'inlineTargetFound' => $selectorFound,
        );
    }

    /** Best-effort check for simple selectors (#id, .class, tag) in static HTML. */
    private static function selectorProbablyPresent($html, $selector)
    {
        $last = trim(preg_replace('/.*[\s>+~]/', '', trim($selector)));
        if ($last === '') {
            return null;
        }
        if (preg_match('/^#([\w-]+)$/', $last, $m)) {
            return (bool) preg_match('/\sid=["\']?' . preg_quote($m[1], '/') . '["\'\s>]/i', $html);
        }
        if (preg_match('/^\.([\w-]+)$/', $last, $m)) {
            return (bool) preg_match('/class=["\'][^"\']*\b' . preg_quote($m[1], '/') . '\b/i', $html);
        }
        if (preg_match('/^[a-z][a-z0-9-]*$/i', $last)) {
            return (bool) preg_match('/<' . preg_quote($last, '/') . '[\s>]/i', $html);
        }
        return null;
    }
}
