<?php

namespace Cosmologist\Gears;

use Throwable;

/**
 * Wrap a PHP stream resource for writing and terminal detection
 */
final class Stream
{
    /** @var resource|null */
    private $resource = null;
    private readonly bool $shouldClose;

    /**
     * Wrap an open stream at its current position
     *
     * @param  resource  $resource       The PHP stream to wrap
     * @param  bool      $delegateClose  Whether this object should close the underlying resource
     * @throws InvalidStreamResourceException If the resource is not an open PHP stream
     */
    public function __construct($resource, bool $delegateClose = false)
    {
        self::assertStream($resource);

        $this->resource    = $resource;
        $this->shouldClose = $delegateClose;
    }

    /**
     * Open a stream for a File using a native fopen() mode
     *
     * The Stream closes the resource by default.
     *
     * @throws File\Exception\FileException If opening the file fails
     */
    public static function fromFile(File $file, string $mode, bool $delegateClose = true): Stream
    {
        return new self($file->fopen($mode), $delegateClose);
    }

    /**
     * Open a stream for a path or stream wrapper URI using a native fopen() mode
     *
     * The Stream closes the resource by default.
     *
     * @throws File\Exception\FileException If opening the path fails
     */
    public static function fromPath(string $path, string $mode, bool $delegateClose = true): Stream
    {
        return self::fromFile(new File($path), $mode, $delegateClose);
    }

    /**
     * Prevent cloning because copies would share the same stream resource
     */
    private function __clone(): void
    {
    }

    /**
     * Release the stream and suppress any error from closing the resource
     */
    public function __destruct()
    {
        try {
            $this->close();
        } catch (Throwable) {
            // Call close() explicitly to handle an error when closing the resource.
        }
    }

    /**
     * Check whether a value is an open PHP stream resource
     */
    public static function isStream($resource): bool
    {
        return is_resource($resource)
            && in_array(get_resource_type($resource), ['stream', 'persistent stream'], true);
    }

    /**
     * Require an open PHP stream resource
     *
     * @throws InvalidStreamResourceException If the value is not an open PHP stream
     */
    public static function assertStream($resource): void
    {
        if (!self::isStream($resource)) {
            throw new InvalidStreamResourceException('Expected an open PHP stream resource');
        }
    }

    /**
     * Check whether the stream's opening mode permits writing
     *
     * @throws StreamClosedException If the stream is closed
     */
    public function isWritable(): bool
    {
        $this->assertOpened();

        // PHP also probes for EOF when gathering metadata, even for write-only wrappers.
        $mode = @stream_get_meta_data($this->resource)['mode'];

        return strpbrk($mode, 'waxc+') !== false;
    }

    /**
     * Require an open stream in a writable mode
     *
     * @throws StreamClosedException If the stream is closed
     * @throws StreamException If the stream mode does not permit writing
     */
    public function assertWritable(): void
    {
        if (!$this->isWritable()) {
            throw new StreamException('The stream is not open for writing');
        }
    }

    /**
     * Check whether the stream is attached to a terminal
     *
     * @throws StreamClosedException If the stream is closed
     */
    public function isTerminal(): bool
    {
        $this->assertOpened();

        return @stream_isatty($this->resource);
    }

    /**
     * Require an open stream attached to a terminal
     *
     * @throws StreamClosedException If the stream is closed
     * @throws StreamException If the stream is not attached to a terminal
     */
    public function assertTerminal(): void
    {
        if (!$this->isTerminal()) {
            throw new StreamException('The stream is not attached to a terminal');
        }
    }

    /**
     * Release the stream and close the underlying resource if this object owns it
     *
     * Calling this method again, or after the resource has already been closed, has no effect.
     *
     * @throws CannotCloseStreamException If closing the stream fails
     */
    public function close(): void
    {
        $resource       = $this->resource;
        $this->resource = null;

        if (!$this->shouldClose || !is_resource($resource)) {
            return;
        }

        try {
            $closed = @fclose($resource);
        } catch (Throwable $exception) {
            throw new CannotCloseStreamException('Unable to close the stream', previous: $exception);
        }

        if (!$closed) {
            throw new CannotCloseStreamException('Unable to close the stream');
        }
    }

    /**
     * Check whether this object still holds an open stream
     */
    public function isOpened(): bool
    {
        return is_resource($this->resource);
    }

    /**
     * Require an open stream
     *
     * @throws StreamClosedException If the stream is closed
     */
    public function assertOpened(): void
    {
        if (!$this->isOpened()) {
            throw new StreamClosedException('The stream is closed');
        }
    }

    /**
     * Write all bytes at the current stream position
     *
     * An empty string makes no write call. Bytes written before a failure remain in the stream.
     *
     * @throws StreamClosedException If the stream is closed
     * @throws StreamException If the stream mode does not permit writing
     * @throws WriteStreamException If writing fails or stops making progress
     */
    public function write(string $data): void
    {
        $this->assertWritable();

        $length = strlen($data);
        $offset = 0;
        $failure = null;

        try {
            while ($offset < $length) {
                $written = @fwrite($this->resource, substr($data, $offset));

                if ($written === false || $written <= 0) {
                    break;
                }

                $offset += $written;
            }
        } catch (Throwable $exception) {
            $failure = $exception;
        }

        if ($offset < $length) {
            throw new WriteStreamException(
                "Unable to complete the stream write: {$offset} of {$length} bytes written",
                previous: $failure,
            );
        }
    }
}
