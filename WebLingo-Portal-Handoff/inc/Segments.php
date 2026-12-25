<?php

class Segments
{
    public static function escapeText($text)
    {
        return str_replace(array('&', '<', '>'), array('&amp;', '&lt;', '&gt;'), (string) $text);
    }

    public static function unescapeText($text)
    {
        $text = str_replace(
            array('&lt;', '&gt;', '&quot;', '&#39;', '&nbsp;'),
            array('<', '>', '"', "'", ' '),
            (string) $text
        );
        $text = preg_replace_callback('/&#x([0-9a-f]+);/i', function ($m) {
            return self::codePoint(hexdec($m[1]));
        }, $text);
        $text = preg_replace_callback('/&#(\d+);/', function ($m) {
            return self::codePoint((int) $m[1]);
        }, $text);
        return str_replace('&amp;', '&', $text);
    }

    private static function codePoint($number)
    {
        if (function_exists('mb_chr')) {
            return mb_chr($number, 'UTF-8');
        }
        return html_entity_decode('&#' . (int) $number . ';', ENT_QUOTES, 'UTF-8');
    }

    public static function normalize($text)
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $text));
    }

    public static function toPlainText($skeleton)
    {
        return self::normalize(self::unescapeText(preg_replace('/<\/?g\d+>/', ' ', (string) $skeleton)));
    }

    public static function hasPlaceholders($skeleton)
    {
        return preg_match('/<g\d+>/', $skeleton) === 1;
    }

    public static function isMeaningful($plain)
    {
        return strlen($plain) >= 2 && preg_match('/\p{L}/u', $plain) === 1;
    }

    public static function placeholdersMatch($source, $translated)
    {
        $sourceTags = array();
        $translatedTags = array();
        preg_match_all('/<\/?g\d+>/', $source, $sourceTags);
        preg_match_all('/<\/?g\d+>/', $translated, $translatedTags);
        $a = $sourceTags[0];
        $b = $translatedTags[0];
        sort($a);
        sort($b);
        if (implode(',', $a) !== implode(',', $b)) {
            return false;
        }
        $stripped = preg_replace('/<\/?g\d+>/', '', $translated);
        return preg_match('/<[a-z\/!][^>]*>/i', $stripped) !== 1;
    }

    public static function splitLongText($text)
    {
        $max = 400;
        if (function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') <= $max : strlen($text) <= $max) {
            return array($text);
        }
        $parts = preg_split('/(\n+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = array();
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/^\n+$/', $part) || strlen($part) <= $max) {
                $out[] = $part;
                continue;
            }
            preg_match_all('/[^.!?؟۔;]+[.!?؟۔;]*\s*/u', $part, $matches);
            $sentences = !empty($matches[0]) ? $matches[0] : array($part);
            $current = '';
            foreach ($sentences as $sentence) {
                if ($current !== '' && strlen($current . $sentence) > $max) {
                    $out[] = $current;
                    $current = '';
                }
                $current .= $sentence;
            }
            if ($current !== '') {
                $out[] = $current;
            }
        }
        return $out ?: array($text);
    }

    public static function wordCount($text)
    {
        $parts = preg_split('/\s+/u', trim($text));
        return $parts ? count(array_filter($parts, 'strlen')) : 0;
    }
}
