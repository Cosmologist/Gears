<?php

namespace Cosmologist\Gears;

class Terminal
{
    public const string CSI = "\033[";
    private const string SGR_MARKER = 'm';
    public const int SGR_RESET = 0;
    public const int SGR_BOLD = 1;
    public const int SGR_FAINT = 2;
    public const int SGR_ITALIC = 3;
    public const int SGR_UNDERLINE = 4;
    public const int SGR_BLINK = 5;
    public const int SGR_RAPID_BLINK = 6;
    public const int SGR_INVERSE = 7;
    public const int SGR_CONCEAL = 8;
    public const int SGR_STRIKETHROUGH = 9;

    /* Standard colors (same as the 4-bit colours) */
    public const int COLOR_BLACK = 30;
    public const int COLOR_RED = 31;
    public const int COLOR_GREEN = 32;
    public const int COLOR_YELLOW = 33;
    public const int COLOR_BLUE = 34;
    public const int COLOR_MAGENTA = 35;
    public const int COLOR_CYAN = 36;
    public const int COLOR_WHITE = 37;
    public const int COLOR_DEFAULT = 39;

    /** Wraps text in an ANSI foreground color and applies SGR attributes. */
    public static function colorize(string $text, int $color, bool $bright = false, int ...$attributes): string
    {
        if ($bright && $color >= self::COLOR_BLACK && $color <= self::COLOR_WHITE) {
            $color += 60;
        }

        $parameters = implode(';', [...$attributes, $color]);

        return self::CSI . $parameters . self::SGR_MARKER
            . $text . self::CSI . self::SGR_RESET . self::SGR_MARKER;
    }
}
