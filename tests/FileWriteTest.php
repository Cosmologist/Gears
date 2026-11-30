<?php

namespace Cosmologist\Gears\Tests;

use Cosmologist\Gears\File;
use Cosmologist\Gears\File\Exception\OpenFileException;
use Cosmologist\Gears\Stream;
use PHPUnit\Framework\TestCase;

class FileWriteTest extends TestCase
{
    public function testStreamAppendsBinaryDataToExistingFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gears-stream-append-');

        try {
            file_put_contents($path, 'existing:');
            $stream = Stream::fromFile(new File($path), 'ab');
            $stream->write("a\0b\r\nlast");
            $stream->close();

            $this->assertSame("existing:a\0b\r\nlast", file_get_contents($path));
        } finally {
            unset($stream);
            unlink($path);
        }
    }

    public function testStreamAppendsThroughFileWrapper(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gears-stream-append-uri-');

        try {
            $stream = Stream::fromFile(new File('file://' . $path), 'ab');
            $stream->write('data');
            $stream->close();

            $this->assertSame('data', file_get_contents($path));
        } finally {
            unset($stream);
            unlink($path);
        }
    }

    public function testStreamAppendModeReportsOpenFailure(): void
    {
        $this->expectException(OpenFileException::class);
        Stream::fromFile(new File(sys_get_temp_dir()), 'ab');
    }
}
