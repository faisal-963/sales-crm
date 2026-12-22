<?php

namespace App\Support;

/**
 * Small fixes for text that mixes Arabic and Latin in a PDF. mPDF orders the letters correctly, but brackets
 * and full stops can end up on the wrong side: "Desk (160 cm)" in an Arabic page would print as "(Desk (160 cm".
 * Invisible direction marks next to them say which side they belong to. (Browsers have <bdi> for this.)
 */
final class Bidi
{
    private const LEFT_TO_RIGHT = "\u{200E}";

    private const RIGHT_TO_LEFT = "\u{200F}";

    /** One line typed by a person, in any language. Its first letter decides which way it reads. */
    public static function text(?string $text): string
    {
        $text = preg_replace(
            ['/\p{Latin}[^\p{Arabic}()]*\([^\p{Arabic}()]*\)/u', '/\p{Arabic}[^\p{Latin}()]*\([^\p{Latin}()]*\)/u'],
            ['$0'.self::LEFT_TO_RIGHT, '$0'.self::RIGHT_TO_LEFT],
            (string) $text,
        );
        $mark = preg_match('/^\P{L}*\p{Arabic}/u', $text) ? self::RIGHT_TO_LEFT : self::LEFT_TO_RIGHT;

        return $mark.$text.$mark;
    }

    /** Numbers, codes and percentages read left to right in both languages: "-30.00", never "30.00-". */
    public static function ltr(string $value): string
    {
        return self::LEFT_TO_RIGHT.$value.self::LEFT_TO_RIGHT;
    }
}
