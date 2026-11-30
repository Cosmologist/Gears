<?php

namespace Cosmologist\Gears\Tests;

use Cosmologist\Gears\CannotCloseStreamException;
use Cosmologist\Gears\File;
use Cosmologist\Gears\InvalidStreamResourceException;
use Cosmologist\Gears\Stream;
use Cosmologist\Gears\StreamClosedException;
use Cosmologist\Gears\StreamException;
use Cosmologist\Gears\WriteStreamException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class StreamTest extends TestCase
{
    public function testBorrowedResourceRemainsOpenAfterClosingWrapper(): void
    {
        $resource = fopen('php://temp', 'w+b');

        try {
            $stream = new Stream($resource);
            $this->assertTrue($stream->isOpened());
            $this->assertTrue($stream->isWritable());

            $stream->write("a\0b");
            $stream->close();
            $stream->close();

            $this->assertFalse($stream->isOpened());
            $this->assertTrue(Stream::isStream($resource));
            rewind($resource);
            $this->assertSame("a\0b", stream_get_contents($resource));
        } finally {
            fclose($resource);
        }
    }

    public function testOwnedResourceClosesExplicitlyAndOnDestruction(): void
    {
        $resource = fopen('php://temp', 'w+b');
        $stream = new Stream($resource, delegateClose: true);
        $stream->close();
        $stream->close();
        $this->assertFalse(Stream::isStream($resource));

        $resource = fopen('php://temp', 'w+b');
        $stream = new Stream($resource, delegateClose: true);
        unset($stream);
        $this->assertFalse(Stream::isStream($resource));
    }

    #[TestWith(['isWritable'])]
    #[TestWith(['isTerminal'])]
    #[TestWith(['write', 'data'])]
    public function testExternalCloseInvalidatesTheStream(string $operation, string ...$arguments): void
    {
        $resource = fopen('php://temp', 'w+b');
        $stream = new Stream($resource, delegateClose: true);
        fclose($resource);

        $this->assertFalse($stream->isOpened());
        $stream->close();
        $this->expectException(StreamClosedException::class);
        $this->expectExceptionMessage('The stream is closed');
        $stream->$operation(...$arguments);
    }

    public function testRejectsNonStreamResources(): void
    {
        $context = stream_context_create();
        $this->assertFalse(Stream::isStream($context));
        $this->expectException(InvalidStreamResourceException::class);
        new Stream($context);
    }

    public function testReadOnlyStreamRejectsWriting(): void
    {
        $stream = Stream::fromPath(__FILE__, 'rb');
        $this->assertFalse($stream->isWritable());
        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('The stream is not open for writing');
        $stream->write('data');
    }

    public function testRegularFileStreamIsNotATerminal(): void
    {
        $stream = Stream::fromFile(new File(__FILE__), 'rb');
        $this->assertFalse($stream->isTerminal());
        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('The stream is not attached to a terminal');
        $stream->assertTerminal();
    }

    public function testWriteReportsBytesWrittenOnZeroProgress(): void
    {
        $this->withLimitedStream(function (Stream $stream): void {
            try {
                $stream->write('abcdef');
                $this->fail('Expected writing to fail when the stream stopped accepting data');
            } catch (WriteStreamException $exception) {
                $this->assertStringContainsString('3 of 6 bytes', $exception->getMessage());
                $this->assertSame('abc', LimitedWriteStream::$data);
            }
        });
    }

    public function testWriteCompletesSeveralShortWrites(): void
    {
        $this->withLimitedStream(function (Stream $stream): void {
            $stream->write('');
            $this->assertSame('', LimitedWriteStream::$data);

            $data = "ab\0cdefghi";
            $stream->write($data);
            $this->assertSame($data, LimitedWriteStream::$data);
            $this->assertGreaterThan(1, LimitedWriteStream::$shortWrites);
        }, intermittent: true);
        $this->assertSame(1, LimitedWriteStream::$closeCalls);
    }

    public function testWriteReportsErrorsFromTheWrapper(): void
    {
        $this->withLimitedStream(function (Stream $stream): void {
            LimitedWriteStream::$failOnWrite = true;

            try {
                $stream->write('data');
                $this->fail('Expected the stream to report the write failure');
            } catch (WriteStreamException $exception) {
                $this->assertStringContainsString('0 of 4 bytes', $exception->getMessage());
                $this->assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
            }
        });
    }

    public function testCloseReportsErrorsFromTheWrapper(): void
    {
        $this->withLimitedStream(function (Stream $stream): void {
            LimitedWriteStream::$failOnClose = true;
            try {
                $stream->close();
                $this->fail('Expected the stream to report the close failure');
            } catch (CannotCloseStreamException $exception) {
                $this->assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
                $this->assertFalse($stream->isOpened());
            }
        });
        $this->assertSame(1, LimitedWriteStream::$closeCalls);
    }

    private function withLimitedStream(callable $test, bool $intermittent = false): void
    {
        LimitedWriteStream::$data = '';
        LimitedWriteStream::$shortWrites = 0;
        LimitedWriteStream::$closeCalls = 0;
        LimitedWriteStream::$failOnClose = false;
        LimitedWriteStream::$failOnWrite = false;
        LimitedWriteStream::$intermittent = $intermittent;
        stream_wrapper_register('gears-limited-stream-test', LimitedWriteStream::class);

        try {
            $stream = Stream::fromFile(new File('gears-limited-stream-test://data'), 'wb');
            $test($stream);
        } finally {
            if (isset($stream)) {
                $stream->close();
            }
            stream_wrapper_unregister('gears-limited-stream-test');
        }
    }
}

class LimitedWriteStream
{
    public $context;

    public static bool $intermittent;
    public static string $data;
    public static int $shortWrites;
    public static int $closeCalls;
    public static bool $failOnClose;
    public static bool $failOnWrite;

    private int $remaining = 3;
    private bool $pause = false;

    public function stream_open($path, $mode, $options, &$openedPath): bool
    {
        return true;
    }

    public function stream_close(): void
    {
        ++self::$closeCalls;

        if (self::$failOnClose) {
            throw new \RuntimeException('Test close failure');
        }
    }

    public function stream_write(string $data): int
    {
        if (self::$failOnWrite) {
            throw new \RuntimeException('Test write failure');
        }

        if (self::$intermittent) {
            // A zero result ends any internal retry in fwrite(), exposing the short write.
            $limit = $this->pause ? 0 : 3;
            $this->pause = !$this->pause;
        } else {
            $limit = $this->remaining;
        }

        $written = min(strlen($data), $limit);
        if (!self::$intermittent) {
            $this->remaining -= $written;
        }
        if ($written > 0 && $written < strlen($data)) {
            ++self::$shortWrites;
        }
        self::$data .= substr($data, 0, $written);

        return $written;
    }
}
