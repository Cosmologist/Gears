<?php

namespace Cosmologist\Gears\Tests;

use Cosmologist\Gears\Stream;
use Cosmologist\Gears\StreamClosedException;
use Cosmologist\Gears\Terminal;
use JsonException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class TerminalTest extends TestCase
{
    public function testBuildsCsiSequences(): void
    {
        self::assertSame("\033[H", Terminal::csi('H'));
        self::assertSame("\033[3;10H", Terminal::csi('H', [3, 10]));
        self::assertSame("\033[?25h", Terminal::csi('h', '?25'));
        self::assertSame("\033[2 q", Terminal::csi('q', [2], ' '));
    }

    public function testColorsAndAttributes(): void
    {
        self::assertSame("\033[1;4;91mtext\033[0m", Terminal::colorize(
            'text', Terminal::COLOR_RED, true, Terminal::SGR_BOLD, Terminal::SGR_UNDERLINE,
        ));
        self::assertSame("\033[39mtext\033[0m", Terminal::colorize('text', Terminal::COLOR_DEFAULT, true));
    }

    public function testJsonKeepsSpellingAndColorsKeysSeparatedFromColonByWhitespace(): void
    {
        $json = <<<'JSON'
{"key" : ["a,\"b",42,-1.5e+20,true,null],"long":"%s"}
JSON;
        $json = sprintf($json, str_repeat('я', 100_000));
        $colored = Terminal::colorizeJson($json);
        self::assertStringContainsString("\033[34m\"key\"\033[0m", $colored);
        self::assertStringContainsString("\033[32m\"a,\\\"b\"\033[0m", $colored);
        self::assertSame($json, self::stripColors($colored));
        self::assertSame(
            str_replace([',42', ',-1', ',true', ',null', '],"long"'], [', 42', ', -1', ', true', ', null', '], "long"'], $json),
            self::stripColors(Terminal::colorizeJson($json, spaceAfterComma: true)),
        );
    }

    public function testJsonArrayKeepsUnicodeAndFloatFractions(): void
    {
        self::assertSame('{"я":1.0}', self::stripColors(Terminal::colorizeJson(['я' => 1.0])));
        $this->expectException(JsonException::class);
        Terminal::colorizeJson([INF]);
    }

    public function testResetSkipsOrdinaryStreamsAndReportsClosedStreams(): void
    {
        $resource = fopen('php://memory', 'w+b');
        $stream = new Stream($resource, delegateClose: true);
        Terminal::reset($stream);
        self::assertSame(0, ftell($resource));

        $stream->close();
        $this->expectException(StreamClosedException::class);
        Terminal::reset($stream);
    }

    #[TestWith(['xterm-256color', "\033[2J\033[H"])]
    #[TestWith(['dumb', ''])]
    public function testResetOnPseudoterminal(string $term, string $expected): void
    {
        if (PHP_OS_FAMILY !== 'Linux' || !is_readable('/dev/ptmx')) {
            self::markTestSkipped('A Linux pseudoterminal is required');
        }

        $script = <<<'SCRIPT'
require $argv[1];
use Cosmologist\Gears\Stream;
use Cosmologist\Gears\Terminal;
Terminal::reset(new Stream(STDOUT));
SCRIPT;
        $process = proc_open(
            [PHP_BINARY, '-r', $script, dirname(__DIR__) . '/vendor/autoload.php'],
            [1 => ['pty'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: ['TERM' => $term],
        );
        self::assertIsResource($process);
        // The PTY master can report EIO when the child's slave closes.
        $output = @stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        self::assertSame(0, proc_close($process), $errors);
        self::assertSame('', $errors);
        self::assertSame($expected, $output);
    }

    private static function stripColors(string $text): string
    {
        return preg_replace('/\x1b\[[0-9;]*m/', '', $text);
    }
}
