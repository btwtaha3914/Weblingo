<?php

/**
 * Text inside images.
 *
 * 1. The scanner lists content images per page (Extractor::collectImages).
 * 2. The tool reads their text in the staff browser (OCR) and sends back each
 *    line with its position and colours; every line becomes a normal source
 *    string, so it is translated by the same pipeline (memory, Chrome,
 *    LibreTranslate) and shows up in Review.
 * 3. The widget draws the translated lines over the image, or, when staff
 *    uploaded a translated version of the image for that language, swaps it in.
 */
class Images
{
    const MAX_UPLOAD = 5242880;

    public static function uploadDir()
    {
        return __DIR__ . '/../uploads';
    }

    public static function hashUrl($url)
    {
        return hash('sha256', (string) $url);
    }

    public static function recordFound($projectId, $pageUrl, $images)
    {
        $count = 0;
        foreach ((array) $images as $image) {
            if (empty($image['url']) || !preg_match('#^https?://#i', $image['url'])) {
                continue;
            }
            $isLogo = !empty($image['isLogo']) ? 1 : 0;
            Database::execute(
                'INSERT INTO site_images (project_id, url, url_hash, page_url, alt, is_logo, enabled, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, \'new\', NOW(), NOW())
                 ON DUPLICATE KEY UPDATE alt = VALUES(alt), updated_at = updated_at',
                array((int) $projectId, substr($image['url'], 0, 1000), self::hashUrl($image['url']), substr((string) $pageUrl, 0, 1000),
                    isset($image['alt']) ? substr($image['alt'], 0, 255) : null, $isLogo, $isLogo ? 0 : 1)
            );
            $count++;
        }
        return $count;
    }

    public static function find($projectId, $imageId)
    {
        $row = Database::one('SELECT * FROM site_images WHERE id = ? AND project_id = ? LIMIT 1', array((int) $imageId, (int) $projectId));
        if (!$row) {
            throw new Exception('Image not found for this website.');
        }
        return $row;
    }

    public static function listForTool($projectId)
    {
        $rows = Database::all('SELECT * FROM site_images WHERE project_id = ? ORDER BY is_logo ASC, id ASC', array((int) $projectId));
        $overrides = self::overridesByImage($projectId);
        $out = array();
        foreach ($rows as $row) {
            $lines = $row['ocr_lines'] ? json_decode($row['ocr_lines'], true) : array();
            $out[] = array(
                'id' => (int) $row['id'],
                'url' => $row['url'],
                'pageUrl' => $row['page_url'],
                'alt' => $row['alt'],
                'isLogo' => (bool) $row['is_logo'],
                'enabled' => (bool) $row['enabled'],
                'status' => $row['status'],
                'width' => (int) $row['natural_width'],
                'height' => (int) $row['natural_height'],
                'lines' => array_map(function ($l) {
                    return $l['text'];
                }, is_array($lines) ? $lines : array()),
                'overrides' => isset($overrides[(int) $row['id']]) ? $overrides[(int) $row['id']] : (object) array(),
            );
        }
        return $out;
    }

    private static function overridesByImage($projectId)
    {
        $rows = Database::all(
            'SELECT o.image_id, o.target_language, o.file FROM image_overrides o
             INNER JOIN site_images i ON i.id = o.image_id WHERE i.project_id = ?',
            array((int) $projectId)
        );
        $out = array();
        foreach ($rows as $row) {
            $out[(int) $row['image_id']][$row['target_language']] = ScriptBuilder::toolBase() . '/uploads/' . rawurlencode($row['file']);
        }
        return $out;
    }

    /** Images the tool still has to read (OCR). */
    public static function pendingOcr($projectId, $limit = 60)
    {
        return Database::all(
            "SELECT id, url FROM site_images WHERE project_id = ? AND enabled = 1 AND status = 'new' ORDER BY id ASC LIMIT " . (int) $limit,
            array((int) $projectId)
        );
    }

    /**
     * Saves OCR lines. Each line: text, x, y, w, h (pixels of the natural
     * image), bg + fg colours (#rrggbb). Lines become source strings.
     */
    public static function saveOcr($projectId, $imageId, $width, $height, $lines, $failed = false)
    {
        $image = self::find($projectId, $imageId);
        $width = max(0, min(20000, (int) $width));
        $height = max(0, min(20000, (int) $height));
        $clean = array();
        foreach (array_slice((array) $lines, 0, 40) as $line) {
            $text = Segments::normalize(isset($line['text']) ? (string) $line['text'] : '');
            if ($text === '' || strlen($text) > 500 || !Segments::isMeaningful($text)) {
                continue;
            }
            $skeleton = Segments::escapeText($text);
            $clean[] = array(
                'text' => $text,
                'hash' => Auth::hashSourceText($skeleton),
                'x' => max(0, (int) (isset($line['x']) ? $line['x'] : 0)),
                'y' => max(0, (int) (isset($line['y']) ? $line['y'] : 0)),
                'w' => max(1, (int) (isset($line['w']) ? $line['w'] : 1)),
                'h' => max(1, (int) (isset($line['h']) ? $line['h'] : 1)),
                'bg' => self::colour(isset($line['bg']) ? $line['bg'] : '', '#ffffff'),
                'fg' => self::colour(isset($line['fg']) ? $line['fg'] : '', '#111111'),
                'bold' => !empty($line['bold']),
                'n' => max(1, min(20, (int) (isset($line['n']) ? $line['n'] : 1))),
            );
        }
        foreach ($clean as $line) {
            $skeleton = Segments::escapeText($line['text']);
            Database::execute(
                'INSERT INTO source_strings (project_id, content_hash, source_text, word_count, context_hint, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE content_hash = content_hash',
                array((int) $projectId, $line['hash'], $skeleton, Segments::wordCount($line['text']), 'image')
            );
        }
        $status = $failed ? 'failed' : (empty($clean) ? 'no_text' : 'ocr_done');
        Database::execute(
            'UPDATE site_images SET natural_width = ?, natural_height = ?, ocr_lines = ?, status = ?, updated_at = NOW() WHERE id = ?',
            array($width, $height, json_encode($clean, JSON_UNESCAPED_UNICODE), $status, (int) $image['id'])
        );
        self::removeUnusedImageTexts($projectId);
        return array('id' => (int) $image['id'], 'status' => $status, 'lines' => count($clean));
    }

    /** Image texts no image uses any more (e.g. after reading an image again). */
    private static function removeUnusedImageTexts($projectId)
    {
        $used = array();
        foreach (Database::all('SELECT ocr_lines FROM site_images WHERE project_id = ? AND ocr_lines IS NOT NULL', array((int) $projectId)) as $row) {
            foreach ((array) json_decode($row['ocr_lines'], true) as $l) {
                if (!empty($l['hash'])) {
                    $used[$l['hash']] = true;
                }
            }
        }
        foreach (Database::all("SELECT id, content_hash FROM source_strings WHERE project_id = ? AND context_hint = 'image'", array((int) $projectId)) as $row) {
            if (!isset($used[$row['content_hash']])) {
                Database::execute('DELETE FROM source_strings WHERE id = ?', array((int) $row['id']));
            }
        }
    }

    private static function colour($value, $fallback)
    {
        return preg_match('/^#[0-9a-f]{6}$/i', (string) $value) ? strtolower($value) : $fallback;
    }

    public static function setEnabled($projectId, $imageId, $enabled)
    {
        $image = self::find($projectId, $imageId);
        Database::execute('UPDATE site_images SET enabled = ?, status = CASE WHEN ? = 1 AND status = \'skipped\' THEN \'new\' ELSE status END WHERE id = ?',
            array($enabled ? 1 : 0, $enabled ? 1 : 0, (int) $image['id']));
    }

    /** Re-read an image on the next run (e.g. after the website changed it). */
    public static function resetOcr($projectId, $imageId)
    {
        $image = self::find($projectId, $imageId);
        Database::execute("UPDATE site_images SET status = 'new', ocr_lines = NULL WHERE id = ?", array((int) $image['id']));
    }

    public static function saveOverride($projectId, $imageId, $lang, $file)
    {
        $image = self::find($projectId, $imageId);
        if (!preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $lang)) {
            throw new Exception('Invalid language.');
        }
        if (!$file || !isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Upload failed. Check the file size limit (5 MB) and try again.');
        }
        if ($file['size'] > self::MAX_UPLOAD) {
            throw new Exception('The image is larger than 5 MB.');
        }
        $info = @getimagesize($file['tmp_name']);
        $types = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp');
        if (!$info || !isset($types[$info[2]])) {
            throw new Exception('Upload a JPG, PNG, GIF or WebP image.');
        }
        $dir = self::uploadDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new Exception('The uploads folder is missing and could not be created. Create "uploads" next to index.php and make it writable.');
        }
        $name = 'img' . (int) $image['id'] . '-' . $lang . '-' . bin2hex(random_bytes(6)) . '.' . $types[$info[2]];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new Exception('Could not save the image. Make the "uploads" folder writable.');
        }
        $old = Database::scalar('SELECT file FROM image_overrides WHERE image_id = ? AND target_language = ?', array((int) $image['id'], $lang));
        Database::execute(
            'INSERT INTO image_overrides (image_id, target_language, file, created_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE file = VALUES(file), created_at = NOW()',
            array((int) $image['id'], $lang, $name)
        );
        if ($old && $old !== $name && is_file($dir . '/' . basename($old))) {
            @unlink($dir . '/' . basename($old));
        }
        return ScriptBuilder::toolBase() . '/uploads/' . rawurlencode($name);
    }

    public static function deleteOverride($projectId, $imageId, $lang)
    {
        $image = self::find($projectId, $imageId);
        $file = Database::scalar('SELECT file FROM image_overrides WHERE image_id = ? AND target_language = ?', array((int) $image['id'], $lang));
        Database::execute('DELETE FROM image_overrides WHERE image_id = ? AND target_language = ?', array((int) $image['id'], $lang));
        if ($file && is_file(self::uploadDir() . '/' . basename($file))) {
            @unlink(self::uploadDir() . '/' . basename($file));
        }
    }

    /** What the widget needs: per image its text boxes and uploaded replacements. */
    public static function forWidget($project)
    {
        $rows = Database::all(
            "SELECT id, url, natural_width, natural_height, ocr_lines FROM site_images
             WHERE project_id = ? AND enabled = 1 AND (status = 'ocr_done' OR id IN (SELECT image_id FROM image_overrides))
             ORDER BY id ASC LIMIT 300",
            array((int) $project['id'])
        );
        $overrides = self::overridesByImage($project['id']);
        $out = array();
        foreach ($rows as $row) {
            $lines = $row['ocr_lines'] ? json_decode($row['ocr_lines'], true) : array();
            $boxes = array();
            foreach (is_array($lines) ? $lines : array() as $l) {
                $boxes[] = array('h' => $l['hash'], 'x' => $l['x'], 'y' => $l['y'], 'w' => $l['w'], 'ht' => $l['h'], 'bg' => $l['bg'], 'fg' => $l['fg'], 'b' => !empty($l['bold']), 'n' => isset($l['n']) ? (int) $l['n'] : 1);
            }
            $out[] = array(
                'url' => $row['url'],
                'w' => (int) $row['natural_width'],
                'h' => (int) $row['natural_height'],
                'lines' => $boxes,
                'swap' => isset($overrides[(int) $row['id']]) ? $overrides[(int) $row['id']] : (object) array(),
            );
        }
        return $out;
    }

    /** Same-origin copy of a website image so the tool can read its pixels (OCR). */
    public static function proxy($projectId, $imageId)
    {
        $image = self::find($projectId, $imageId);
        $fetched = Extractor::fetchHtml($image['url'], 10000);
        $type = $fetched['contentType'];
        if (!preg_match('#^image/(png|jpe?g|gif|webp|bmp)#', $type)) {
            throw new Exception('Not a supported image (' . ($type ?: 'unknown type') . ').');
        }
        return array('type' => $type, 'body' => $fetched['html']);
    }
}
