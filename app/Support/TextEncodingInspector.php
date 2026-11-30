<?php

namespace App\Support;

final class TextEncodingInspector
{
    public static function flags(string $text): array
    {
        if (! mb_check_encoding($text, 'UTF-8')) return ['invalid_utf8'];
        $flags = [];
        if (str_contains($text, "\u{FFFD}")) $flags[] = 'replacement_character';
        if (preg_match('/(?:\x{00C3}[\x{0080}-\x{00BF}]|\x{00C2}[\x{0080}-\x{00BF}]|\x{00E0}[\x{00A4}-\x{00AF}]|\x{00E2}[\x{0080}-\x{00BF}\x{20AC}]|\x{00F0}[\x{009F}\x{0178}])/u', $text)) $flags[] = 'possible_mojibake';
        return $flags;
    }

    /** A review proposal only. Reversibility is not proof of the author's intent. */
    public static function proposal(string $text): ?string
    {
        if (self::flags($text) !== ['possible_mojibake']) return null;
        $original = $text;
        for ($pass = 0; $pass < 3; $pass++) {
            $next = preg_replace_callback('/[\x{0080}-\x{00FF}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2013}-\x{201E}\x{2020}-\x{2022}\x{2026}\x{2030}\x{2039}\x{203A}\x{20AC}\x{2122}]+/u', function ($match) {
                foreach (['Windows-1252', 'ISO-8859-1'] as $encoding) {
                    $bytes = mb_convert_encoding($match[0], $encoding, 'UTF-8');
                    if ($bytes === false || ! mb_check_encoding($bytes, 'UTF-8') || $bytes === $match[0]) continue;
                    if (mb_convert_encoding($bytes, 'UTF-8', $encoding) !== $match[0]) continue;
                    return $bytes;
                }
                return $match[0];
            }, $text);
            if ($next === $text) break;
            $text = $next;
        }
        return $text !== $original && self::flags($text) === [] ? $text : null;
    }
}
