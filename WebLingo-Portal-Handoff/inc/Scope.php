<?php

/**
 * Which pages belong to a project.
 *
 *  - 'site':    the whole website, also when the project address is a page in it.
 *  - 'section': only the given link and the pages related to it. For
 *               https://example.com/portal/dashboard.php that is /portal/...
 *               Signed in with a test account, pages outside that folder also
 *               belong to it when they need the sign-in (a portal menu can lead
 *               from /dashboard to /channels). Public pages never do.
 *  - '':        not chosen yet: the folder of the link is used, if it has one.
 *
 * The choice is asked in step 1 and step 3 and kept in the widget settings
 * (the widget itself ignores it).
 */
class Scope
{
    /** extraction_status of a page outside the folder that opened with the portal session. */
    const PORTAL_PAGE = 'portal';

    public static function setting($project)
    {
        return ScriptBuilder::settingsFor($project)['scanScope'];
    }

    /** The address is a page or folder of a website, not its home page. */
    public static function hasPath($project)
    {
        return !self::isHome($project['base_url']);
    }

    public static function isHome($url)
    {
        return (bool) preg_match('#^/*(index\.(html?|php|aspx?|jsp))?$#i', (string) parse_url($url, PHP_URL_PATH));
    }

    /** '/portal' for /portal/, /portal/dashboard.php and /portal/login; '/dashboard' for /dashboard; '' for /page.html */
    public static function folder($project)
    {
        $path = rtrim(rawurldecode((string) parse_url($project['base_url'], PHP_URL_PATH)), '/');
        if ($path !== '' && (pathinfo($path, PATHINFO_EXTENSION) !== '' || PortalSession::isLoginPath($path))) {
            $path = substr($path, 0, (int) strrpos($path, '/'));
        }
        return $path;
    }

    public static function isSection($project)
    {
        $setting = self::setting($project);
        if ($setting === 'site' || !self::hasPath($project)) return false;
        return $setting === 'section' || self::folder($project) !== '' || PortalSession::get($project['id']) !== null;
    }

    /** Decided by the address alone (no requests). */
    public static function contains($project, $url)
    {
        if (!self::isSection($project)) return true;
        $folder = self::folder($project);
        $url = self::normalize($url);
        if (!Extractor::sameOrigin($project['base_url'], $url)) return false;
        $path = rtrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
        if ($folder !== '') {
            return $path === $folder || strpos($path, $folder . '/') === 0;
        }
        // A page in the root folder, e.g. /blog.html: itself, /blog/... and /blog-details.php
        $own = rtrim(rawurldecode((string) parse_url($project['base_url'], PHP_URL_PATH)), '/');
        $stem = preg_replace('/\.[A-Za-z0-9]+$/', '', $own);
        return $path === $own || (strlen($stem) > 1 && (bool) preg_match('#^' . preg_quote($stem, '#') . '([/_-]|$)#', $path));
    }

    /** Pages the scan may open now; may ask the website whether a page needs the sign-in. */
    public static function allows($project, $url)
    {
        if (self::contains($project, $url)) return true;
        return PortalSession::get($project['id']) !== null && PortalSession::isPortalPage($project, $url);
    }

    /** A page stored by an earlier scan. */
    public static function hasPage($project, $page)
    {
        return self::contains($project, $page['url_path']) || $page['extraction_status'] === self::PORTAL_PAGE;
    }

    /**
     * Page ids to count and show, or null when all stored pages belong to the
     * project. Only after the user chose "this link": public pages of an
     * earlier scan stay stored but no longer count.
     */
    public static function pageIds($project)
    {
        if (self::setting($project) !== 'section' || !self::isSection($project)) return null;
        $all = Repository::pages($project['id']);
        $ids = array();
        foreach ($all as $page) {
            if (self::hasPage($project, $page)) $ids[] = (int) $page['id'];
        }
        return count($ids) === count($all) ? null : $ids;
    }

    /** Path the installed script is limited to ('' = every page it is installed on). */
    public static function widgetPath($project)
    {
        $setting = self::setting($project);
        if ($setting === 'site') return '';
        $path = $setting === 'section' ? self::folder($project) : Extractor::projectPathScope($project['base_url']);
        if ($path === '') return '';
        foreach (Repository::pages($project['id']) as $page) {
            if ($page['extraction_status'] === self::PORTAL_PAGE && !self::contains($project, $page['url_path'])) return '';
        }
        return $path;
    }

    public static function summary($project)
    {
        $folder = self::folder($project);
        return array(
            'ask' => self::hasPath($project),
            'mode' => self::isSection($project) ? 'section' : 'site',
            'chosen' => self::setting($project) !== '',
            'label' => $folder !== '' ? $folder . '/' : (string) parse_url($project['base_url'], PHP_URL_PATH),
        );
    }

    /** /portal/../browse.php -> /browse.php */
    public static function normalize($url)
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (strpos($path, '/.') === false) return $url;
        $out = array();
        $parts = explode('/', $path);
        $last = end($parts);
        foreach ($parts as $part) {
            if ($part === '..') array_pop($out);
            elseif ($part !== '' && $part !== '.') $out[] = $part;
        }
        $clean = '/' . implode('/', $out) . ($out && in_array($last, array('', '.', '..'), true) ? '/' : '');
        $at = strpos($url, $path);
        return substr($url, 0, $at) . $clean . substr($url, $at + strlen($path));
    }
}
