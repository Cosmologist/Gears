<?php

namespace Cosmologist\Gears;

/**
 * @see https://en.wikipedia.org/wiki/ANSI_escape_code
 */
class Terminal
{
    public const string CSI = "\033[";

    /** ED - Erase Display commands */
    private const string ED_MARKER = 'J';
    private const int ED_FROM_CURSOR = 0;
    private const int ED_TO_CURSOR = 1;
    private const int ED_ALL = 2;

    /** CUP - Cursor Position commands */
    private const string CUP_MARKER = 'H';

    /** SGR - Select Graphic Rendition commands */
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

    /**
     * Builds a CSI sequence from its parameters, optional intermediate bytes and final byte.
     *
     * @param list<int>|string $parameters Numeric parameters or the encoded parameter bytes
     */
    public static function csi(string $marker, array|string $parameters = [], string $intermediateBytes = ''): string
    {
        if (is_array($parameters)) {
            $parameters = implode(';', $parameters);
        }

        return self::CSI . $parameters . $intermediateBytes . $marker;
    }

    /**
     * Clears the terminal screen and moves the cursor home, preserving scrollback.
     * Skips non-terminal streams and terminals with TERM=dumb.
     *
     * @throws StreamException If the stream is closed or the terminal write fails
     */
    public static function reset(Stream $output): void
    {
        if (!$output->isTerminal() || self::isDumb()) {
            return;
        }

        $output->write(self::csi(self::ED_MARKER, [self::ED_ALL]) . self::csi(self::CUP_MARKER));
    }

    /** Wraps text in an ANSI foreground color and applies SGR attributes. */
    public static function colorize(string $text, int $color, bool $bright = false, int ...$attributes): string
    {
        // The eight standard colors have corresponding bright foreground codes.
        if ($bright && $color >= self::COLOR_BLACK && $color <= self::COLOR_WHITE) {
            $color += 60;
        }

        return self::csi(self::SGR_MARKER, [...$attributes, $color])
            . $text . self::csi(self::SGR_MARKER, [self::SGR_RESET]);
    }

    /** Applies ANSI colors to JSON tokens and optionally adds missing spaces after commas. */
    public static function colorizeJson(array|string $json, bool $spaceAfterComma = false): string
    {
        if (is_array($json)) {
            $json = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        }
        $themeBuiltin = [
            'brace'   => self::COLOR_CYAN,
            'bracket' => self::COLOR_WHITE,
            'key'     => self::COLOR_BLUE,
            'string'  => self::COLOR_GREEN,
            'float'   => self::COLOR_YELLOW,
            'int'     => self::COLOR_YELLOW,
            'boolean' => self::COLOR_MAGENTA,
            'null'    => self::COLOR_WHITE,
        ];

        $jsonTokens = <<<'REGEX'
~(?<key>"(?:[^"\\]++|\\.)*+")(?=[\x20\t\r\n]*:)
|(?<string>"(?:[^"\\]++|\\.)*+")
|(?<float>-?\d+(?:\.\d+(?:[eE][+-]?\d+)?|[eE][+-]?\d+))
|(?<int>-?\d+)
|(?<boolean>true|false)
|(?<null>null)
|(?<brace>[{}])
|(?<bracket>(?<commaWithoutSpace>,)(?=\S)|[\[\],:])~x
REGEX;

        $colorizeToken = static function (array $matches) use ($themeBuiltin, $spaceAfterComma): string {
            $space = $spaceAfterComma && ($matches['commaWithoutSpace'] ?? '') === ',' ? ' ' : '';

            foreach ($themeBuiltin as $name => $color) {
                if (($matches[$name] ?? '') !== '') {
                    return self::colorize($matches[0], $color) . $space;
                }
            }

            return $matches[0];
        };

        return preg_replace_callback($jsonTokens, $colorizeToken, $json) ?? $json;
    }

    /** Checks whether TERM identifies a minimal terminal. */
    public static function isDumb(): bool
    {
        return getenv('TERM') === 'dumb';
    }
}
