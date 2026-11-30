<?php

namespace Cosmologist\Gears\Tests;

use Cosmologist\Gears\File;
use Cosmologist\Gears\File\Exception\FileException;
use PHPUnit\Framework\TestCase;

class FileTest extends TestCase
{
    public function testCloneIsForbidden()
    {
        $file = new File('php://temp');

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('__clone');
        clone $file;
    }

    public function testDestroyingFileReleasesAdvisoryLock(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gears-lock-');
        $file = new File($path);
        $handle = fopen($path, 'c+b');

        try {
            $file->advisoryLock();
            $this->assertFalse(flock($handle, LOCK_EX | LOCK_NB));
            unset($file);

            $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        } finally {
            unset($file);
            fclose($handle);
            unlink($path);
        }
    }

    public function testFileTypeChecksUsePathEvenWithAnOpenStream()
    {
        $path = sys_get_temp_dir() . '/gears-file-type-' . bin2hex(random_bytes(8));
        $file = new File($path);
        file_put_contents($path, 'original');
        $handle = $file->fopen('rb');

        try {
            $this->assertFalse($file->isDirectory());
            $this->assertTrue($file->isFile());

            rename($path, $path . '.original');
            mkdir($path);
            clearstatcache(true, $path);

            $this->assertTrue($file->isDirectory());
            $this->assertFalse($file->isFile());
            $this->assertSame('original', stream_get_contents($handle));
        } finally {
            fclose($handle);
            if (is_dir($path)) {
                rmdir($path);
            }
            if (is_file($path . '.original')) {
                unlink($path . '.original');
            }
        }
    }

    public function testChmodChangesPermissionsAndReturnsSameFile()
    {
        $path = tempnam(sys_get_temp_dir(), 'gears-chmod-');
        $file = new File($path);

        try {
            foreach ([0640, 0600] as $permissions) {
                $this->assertSame($file, $file->chmod($permissions));
                clearstatcache(true, $path);
                $this->assertSame($permissions, fileperms($path) & 0777);
            }
        } finally {
            unlink($path);
        }
    }

    public function testChmodChangesDirectoryPermissions()
    {
        $path = sys_get_temp_dir() . '/gears-chmod-' . bin2hex(random_bytes(8));
        mkdir($path, 0700);

        try {
            (new File($path))->chmod(0750);
            clearstatcache(true, $path);
            $this->assertSame(0750, fileperms($path) & 0777);
        } finally {
            rmdir($path);
        }
    }

    public function testChmodThrowsForMissingPath()
    {
        $path = sys_get_temp_dir() . '/gears-chmod-missing-' . bin2hex(random_bytes(8));

        $this->expectException(FileException::class);
        $this->expectExceptionMessage($path);

        (new File($path))->chmod(0600);
    }
}
