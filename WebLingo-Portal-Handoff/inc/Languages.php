<?php

class Languages
{
    public static function catalog()
    {
        return array(
            array('code' => 'en', 'name' => 'English', 'nativeName' => 'English', 'rtl' => false),
            array('code' => 'es', 'name' => 'Spanish', 'nativeName' => 'Español', 'rtl' => false),
            array('code' => 'fr', 'name' => 'French', 'nativeName' => 'Français', 'rtl' => false),
            array('code' => 'de', 'name' => 'German', 'nativeName' => 'Deutsch', 'rtl' => false),
            array('code' => 'ar', 'name' => 'Arabic', 'nativeName' => 'العربية', 'rtl' => true),
            array('code' => 'ur', 'name' => 'Urdu', 'nativeName' => 'اردو', 'rtl' => true),
            array('code' => 'zh', 'name' => 'Chinese (Simplified)', 'nativeName' => '简体中文', 'rtl' => false),
            array('code' => 'zh-tw', 'name' => 'Chinese (Traditional)', 'nativeName' => '繁體中文', 'rtl' => false),
            array('code' => 'it', 'name' => 'Italian', 'nativeName' => 'Italiano', 'rtl' => false),
            array('code' => 'pt', 'name' => 'Portuguese', 'nativeName' => 'Português', 'rtl' => false),
            array('code' => 'pt-br', 'name' => 'Portuguese (Brazil)', 'nativeName' => 'Português (Brasil)', 'rtl' => false),
            array('code' => 'ru', 'name' => 'Russian', 'nativeName' => 'Русский', 'rtl' => false),
            array('code' => 'ja', 'name' => 'Japanese', 'nativeName' => '日本語', 'rtl' => false),
            array('code' => 'ko', 'name' => 'Korean', 'nativeName' => '한국어', 'rtl' => false),
            array('code' => 'hi', 'name' => 'Hindi', 'nativeName' => 'हिन्दी', 'rtl' => false),
            array('code' => 'bn', 'name' => 'Bengali', 'nativeName' => 'বাংলা', 'rtl' => false),
            array('code' => 'tr', 'name' => 'Turkish', 'nativeName' => 'Türkçe', 'rtl' => false),
            array('code' => 'nl', 'name' => 'Dutch', 'nativeName' => 'Nederlands', 'rtl' => false),
            array('code' => 'pl', 'name' => 'Polish', 'nativeName' => 'Polski', 'rtl' => false),
            array('code' => 'sv', 'name' => 'Swedish', 'nativeName' => 'Svenska', 'rtl' => false),
            array('code' => 'da', 'name' => 'Danish', 'nativeName' => 'Dansk', 'rtl' => false),
            array('code' => 'nb', 'name' => 'Norwegian', 'nativeName' => 'Norsk bokmål', 'rtl' => false),
            array('code' => 'fi', 'name' => 'Finnish', 'nativeName' => 'Suomi', 'rtl' => false),
            array('code' => 'he', 'name' => 'Hebrew', 'nativeName' => 'עברית', 'rtl' => true),
            array('code' => 'fa', 'name' => 'Persian', 'nativeName' => 'فارسی', 'rtl' => true),
            array('code' => 'id', 'name' => 'Indonesian', 'nativeName' => 'Bahasa Indonesia', 'rtl' => false),
            array('code' => 'ms', 'name' => 'Malay', 'nativeName' => 'Bahasa Melayu', 'rtl' => false),
            array('code' => 'th', 'name' => 'Thai', 'nativeName' => 'ไทย', 'rtl' => false),
            array('code' => 'vi', 'name' => 'Vietnamese', 'nativeName' => 'Tiếng Việt', 'rtl' => false),
            array('code' => 'uk', 'name' => 'Ukrainian', 'nativeName' => 'Українська', 'rtl' => false),
            array('code' => 'el', 'name' => 'Greek', 'nativeName' => 'Ελληνικά', 'rtl' => false),
            array('code' => 'cs', 'name' => 'Czech', 'nativeName' => 'Čeština', 'rtl' => false),
            array('code' => 'ro', 'name' => 'Romanian', 'nativeName' => 'Română', 'rtl' => false),
            array('code' => 'hu', 'name' => 'Hungarian', 'nativeName' => 'Magyar', 'rtl' => false),
            array('code' => 'bg', 'name' => 'Bulgarian', 'nativeName' => 'Български', 'rtl' => false),
            array('code' => 'sk', 'name' => 'Slovak', 'nativeName' => 'Slovenčina', 'rtl' => false),
            array('code' => 'sw', 'name' => 'Swahili', 'nativeName' => 'Kiswahili', 'rtl' => false),
            array('code' => 'tl', 'name' => 'Tagalog', 'nativeName' => 'Tagalog', 'rtl' => false),
            array('code' => 'az', 'name' => 'Azerbaijani', 'nativeName' => 'Azərbaycan', 'rtl' => false),
            array('code' => 'ca', 'name' => 'Catalan', 'nativeName' => 'Català', 'rtl' => false),
        );
    }

    public static function info($code)
    {
        $lower = strtolower((string) $code);
        foreach (self::catalog() as $language) {
            if ($language['code'] === $lower) {
                return $language;
            }
        }
        return array(
            'code' => $lower,
            'name' => strtoupper($lower),
            'nativeName' => strtoupper($lower),
            'rtl' => self::isRtl($lower),
        );
    }

    public static function map()
    {
        $map = array();
        foreach (self::catalog() as $language) {
            $map[$language['code']] = $language;
        }
        return $map;
    }

    public static function isRtl($code)
    {
        $base = strtolower(explode('-', (string) $code)[0]);
        return in_array($base, array('ar', 'ur', 'he', 'fa', 'ps', 'sd', 'ug', 'yi'), true);
    }

    public static function toEngineCode($code)
    {
        $aliases = array(
            'zh' => 'zh-Hans',
            'zh-cn' => 'zh-Hans',
            'zh-tw' => 'zh-Hant',
            'pt-br' => 'pt-BR',
            'no' => 'nb',
        );
        $lower = strtolower(trim((string) $code));
        return isset($aliases[$lower]) ? $aliases[$lower] : $lower;
    }

    /** Country flag file (assets/flags/<cc>.svg) shown for a language. */
    public static function flagCountry($code, $englishFlag = 'gb')
    {
        $map = array(
            'en' => $englishFlag === 'us' ? 'us' : 'gb', 'es' => 'es', 'fr' => 'fr', 'de' => 'de', 'ar' => 'sa', 'ur' => 'pk',
            'zh' => 'cn', 'zh-tw' => 'tw', 'it' => 'it', 'pt' => 'pt', 'pt-br' => 'br', 'ru' => 'ru', 'ja' => 'jp',
            'ko' => 'kr', 'hi' => 'in', 'bn' => 'bd', 'tr' => 'tr', 'nl' => 'nl', 'pl' => 'pl', 'sv' => 'se', 'da' => 'dk',
            'nb' => 'no', 'no' => 'no', 'fi' => 'fi', 'he' => 'il', 'fa' => 'ir', 'id' => 'id', 'ms' => 'my', 'th' => 'th',
            'vi' => 'vn', 'uk' => 'ua', 'el' => 'gr', 'cs' => 'cz', 'ro' => 'ro', 'hu' => 'hu', 'bg' => 'bg', 'sk' => 'sk',
            'sw' => 'ke', 'tl' => 'ph', 'az' => 'az', 'ca' => 'es-ct',
        );
        $code = strtolower((string) $code);
        $cc = isset($map[$code]) ? $map[$code] : 'xx';
        return is_file(__DIR__ . '/../assets/flags/' . $cc . '.svg') ? $cc : 'xx';
    }

    public static function flagUrl($code, $englishFlag = 'gb')
    {
        return ScriptBuilder::toolBase() . '/assets/flags/' . self::flagCountry($code, $englishFlag) . '.svg';
    }

    /** Inline flag for scripts that must work without the tool server. */
    public static function flagDataUri($code, $englishFlag = 'gb')
    {
        $svg = @file_get_contents(__DIR__ . '/../assets/flags/' . self::flagCountry($code, $englishFlag) . '.svg');
        return $svg ? 'data:image/svg+xml;base64,' . base64_encode($svg) : '';
    }

    public static function flag($code)
    {
        $code = strtolower((string) $code);
        $special = array(
            'en' => '🇬🇧', 'zh' => '🇨🇳', 'zh-cn' => '🇨🇳', 'zh-tw' => '🇹🇼',
            'pt-br' => '🇧🇷', 'nb' => '🇳🇴', 'no' => '🇳🇴', 'he' => '🇮🇱',
            'tl' => '🇵🇭', 'uk' => '🇺🇦', 'sw' => '🇰🇪', 'az' => '🇦🇿',
            'ca' => '🇦🇩', 'ms' => '🇲🇾', 'id' => '🇮🇩', 'vi' => '🇻🇳',
        );
        if (isset($special[$code])) {
            return $special[$code];
        }
        $base = explode('-', $code)[0];
        if (strlen($base) !== 2) {
            return '🌐';
        }
        return self::unicodeChar(0x1F1E6 + ord($base[0]) - 97) . self::unicodeChar(0x1F1E6 + ord($base[1]) - 97);
    }

    private static function unicodeChar($codePoint)
    {
        if (function_exists('mb_chr')) {
            return mb_chr($codePoint, 'UTF-8');
        }
        if ($codePoint <= 0x7F) {
            return chr($codePoint);
        }
        if ($codePoint <= 0x7FF) {
            return chr(0xC0 | ($codePoint >> 6)) . chr(0x80 | ($codePoint & 0x3F));
        }
        if ($codePoint <= 0xFFFF) {
            return chr(0xE0 | ($codePoint >> 12)) . chr(0x80 | (($codePoint >> 6) & 0x3F)) . chr(0x80 | ($codePoint & 0x3F));
        }
        return chr(0xF0 | ($codePoint >> 18)) . chr(0x80 | (($codePoint >> 12) & 0x3F)) . chr(0x80 | (($codePoint >> 6) & 0x3F)) . chr(0x80 | ($codePoint & 0x3F));
    }
}
