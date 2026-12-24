<?php declare(strict_types=1);

namespace Amp\File\Test;

use Amp\ByteStream\ClosedException;
use Amp\File;
use Amp\File\LockType;
use Amp\File\Whence;

use function Amp\async;

abstract class FileTest extends FilesystemTest
{
    protected File\FilesystemDriver $driver;

    public function testWrite(): void
    {
        $path = Fixture::path() . "/write";
        $handle = $this->driver->openFile($path, "c+");
        $this->assertSame(0, $handle->tell());

        $handle->write("foo");
        $handle->write("bar");
        $handle->seek(0);
        $contents = $handle->read();
        $this->assertSame(6, $handle->tell());
        $this->assertTrue($handle->eof());
        $this->assertSame("foobar", $contents);

        $handle->close();

        $handle = $this->driver->openFile($path, "c+");
        $handle->seek(0, Whence::End);
        $this->assertSame(6, $handle->tell());

        $handle->close();
    }

    public function testWriteTruncate(): void
    {
        $path = Fixture::path() . "/write";
        $handle = $this->driver->openFile($path, "c+");
        $this->assertSame(0, $handle->tell());

        $handle->write("foo");
        $handle->write("bar");
        $handle->seek(0);
        $contents = $handle->read();
        $this->assertSame(6, $handle->tell());
        $this->assertTrue($handle->eof());
        $this->assertSame("foobar", $contents);

        $handle->close();

        $handle = $this->driver->openFile($path, "w+");
        $handle->seek(0, Whence::End);
        $this->assertSame(0, $handle->tell());

        $handle->close();
    }

    public function testEmptyWrite(): void
    {
        $path = Fixture::path() . "/write";

        $handle = $this->driver->openFile($path, "c+");
        $this->assertSame(0, $handle->tell());

        $handle->write("");
        $this->assertSame(0, $handle->tell());

        $handle->close();
    }

    public function testWriteAfterClose(): void
    {
        $path = Fixture::path() . "/write";
        $handle = $this->driver->openFile($path, "c+");
        $handle->close();

        $this->expectException(ClosedException::class);
        $handle->write("bar");
    }

    public function testDoubleClose(): void
    {
        $path = Fixture::path() . "/write";
        /** @var File\File $handle */
        $handle = $this->driver->openFile($path, "c+");
        $handle->close();
        $handle->close();

        $this->expectNotToPerformAssertions();
    }

    public function testWriteAfterEnd(): void
    {
        $path = Fixture::path() . "/write";
        $handle = $this->driver->openFile($path, "c+");
        $this->assertSame(0, $handle->tell());
        $handle->end("foo");

        $this->expectException(ClosedException::class);
        $handle->write("bar");
    }

    public function testWriteInAppendMode(): void
    {
        $path = Fixture::path() . "/write";
        $this->driver->write($path, 'previous');
        $handle = $this->driver->openFile($path, "a+");
        $this->assertSame(8, $handle->tell());
        $handle->write("bar");
        $handle->write("foo");
        $handle->write("baz");
        $this->assertSame(17, $handle->tell());
        $handle->seek(0);
        $this->assertSame(0, $handle->tell());
        $this->assertSame("previousbarfoobaz", $handle->read());
    }

    public function testReadInAppendMode(): void
    {
        $path = Fixture::path() . "/read-append";
        $this->driver->write($path, 'previous');
        $handle = $this->driver->openFile($path, "a+");
        $this->assertSame(8, $handle->tell());
        $this->assertNull($handle->read());
        $this->assertSame(0, $handle->seek(0));
        $this->assertSame('previous', $handle->read());
    }

    public function testReadingToEnd(): void
    {
        $handle = $this->driver->openFile(__FILE__, "r");
        $contents = "";
        $position = 0;

        $stat = $this->driver->getStatus(__FILE__);
        $chunkSize = (int) \floor(($stat["size"] / 5));

        while (!$handle->eof()) {
            $chunk = $handle->read(length: $chunkSize);
            $contents .= $chunk;
            $position += \strlen($chunk ?? '');
            $this->assertSame($position, $handle->tell());
        }

        $this->assertNull($handle->read());
        $this->assertSame($this->driver->read(__FILE__), $contents);

        $handle->close();
    }

    public function testSequentialReads(): void
    {
        $handle = $this->driver->openFile(__FILE__, "r");

        $contents = "";
        $contents .= $handle->read(length: 10);
        $contents .= $handle->read(length: 10);

        $expected = \substr($this->driver->read(__FILE__), 0, 20);
        $this->assertSame($expected, $contents);

        $handle->close();
    }

    public function testReadingFromOffset(): void
    {
        $handle = $this->driver->openFile(__FILE__, "r");
        $this->assertSame(0, $handle->tell());
        $handle->seek(10);
        $this->assertSame(10, $handle->tell());
        $chunk = $handle->read(length: 90);
        $this->assertSame(100, $handle->tell());
        $expected = \substr($this->driver->read(__FILE__), 10, 90);
        $this->assertSame($expected, $chunk);

        $handle->close();
    }

    public function testSeekThrowsOnInvalidWhence(): void
    {
        $this->expectException(\Error::class);

        $handle = $this->driver->openFile(__FILE__, "r");

        try {
            $handle->seek(0, 99999);
        } finally {
            $handle->close();
        }
    }

    public function testSeekSetCur(): void
    {
        $handle = $this->driver->openFile(__FILE__, "r");
        $this->assertSame(0, $handle->tell());
        $handle->seek(10);
        $this->assertSame(10, $handle->tell());
        $handle->seek(-10, File\Whence::Current);
        $this->assertSame(0, $handle->tell());
        $handle->close();
    }

    public function testSeekSetEnd(): void
    {
        $size = \filesize(__FILE__);
        $handle = $this->driver->openFile(__FILE__, "r");
        $this->assertSame(0, $handle->tell());
        $handle->seek(-10, File\Whence::End);
        $this->assertSame($size - 10, $handle->tell());
        $handle->close();
    }

    public function testPath(): void
    {
        $handle = $this->driver->openFile(__FILE__, "r");
        $this->assertSame(__FILE__, $handle->getPath());
        $handle->close();
    }

    public function testMode(): void
    {
        $handle = $this->driver->openFile(__FILE__, "r");
        $this->assertSame("r", $handle->getMode());
        $this->assertFalse($handle->isWritable());
        $handle->close();
    }

    public function testClose(): void
    {
        $handle = $this->driver->openFile(__FILE__, "r");
        $handle->close();

        $this->expectException(ClosedException::class);
        $handle->read();
    }

    public function testCloseWithPendingWrites(): void
    {
        $path = Fixture::path() . "/write";

        $handle = $this->driver->openFile($path, "c+");

        $data = "data";
        $writeFuture = async($handle->write(...), $data);
        $closeFuture = async($handle->close(...));

        $writeFuture->await();
        $closeFuture->await();

        $this->assertSame($data, $this->driver->read($path));
    }

    public function testReadAfterCloseDoesNotReadOtherFile(): void
    {
        $path = Fixture::path() . "/read";
        $other = Fixture::path() . "/other";
        $this->driver->write($path, "foo");
        $this->driver->write($other, "bar");

        $handle = $this->driver->openFile($path, "r");
        $handle->close();

        $otherHandle = $this->driver->openFile($other, "r");

        $this->expectException(ClosedException::class);

        try {
            $handle->read();
        } finally {
            $otherHandle->close();
        }
    }

    public function testWriteAfterCloseDoesNotWriteOtherFile(): void
    {
        $path = Fixture::path() . "/write";
        $other = Fixture::path() . "/other";
        $this->driver->write($other, "foo");

        $handle = $this->driver->openFile($path, "c+");
        $handle->close();

        $otherHandle = $this->driver->openFile($other, "c+");

        try {
            $handle->write("bar");
            self::fail("Writing to a closed file did not throw");
        } catch (ClosedException) {
            self::assertSame("foo", $this->driver->read($other));
        } finally {
            $otherHandle->close();
        }
    }

    public function testTruncateAfterCloseDoesNotTruncateOtherFile(): void
    {
        $path = Fixture::path() . "/write";
        $other = Fixture::path() . "/other";
        $this->driver->write($other, "foo");

        $handle = $this->driver->openFile($path, "c+");
        $handle->close();

        $otherHandle = $this->driver->openFile($other, "c+");

        try {
            $handle->truncate(0);
            self::fail("Truncating a closed file did not throw");
        } catch (ClosedException) {
            self::assertSame("foo", $this->driver->read($other));
        } finally {
            $otherHandle->close();
        }
    }

    /**
     * @depends testWrite
     */
    public function testTruncateToSmallerSize(): void
    {
        $path = Fixture::path() . "/write";
        $handle = $this->driver->openFile($path, "c+");

        $handle->write("foo");
        $handle->write("bar");
        $handle->truncate(4);
        $handle->seek(0);
        $contents = $handle->read();
        $this->assertTrue($handle->eof());
        $this->assertSame("foob", $contents);

        $handle->write("bar");
        $this->assertSame(7, $handle->tell());
        $handle->seek(0);
        $contents = $handle->read();
        $this->assertSame("foobbar", $contents);

        $handle->close();
    }

    /**
     * @depends testWrite
     */
    public function testTruncateToLargerSize(): void
    {
        $path = Fixture::path() . "/write";
        $handle = $this->driver->openFile($path, "c+");

        $handle->write("foo");
        $handle->truncate(6);
        $this->assertSame(3, $handle->tell());
        $handle->seek(0);
        $contents = $handle->read();
        $this->assertTrue($handle->eof());
        $this->assertSame("foo\0\0\0", $contents);

        $handle->write("bar");
        $this->assertSame(9, $handle->tell());
        $handle->seek(0);
        $contents = $handle->read();
        $this->assertSame("foo\0\0\0bar", $contents);

        $handle->close();
    }

    public function testLock(): void
    {
        $path = Fixture::path() . "/lock";
        $handle = $this->driver->openFile($path, "c+");

        $handle->lock(LockType::Shared);
        self::assertSame(LockType::Shared, $handle->getLockType());

        $handle->lock(LockType::Exclusive);
        self::assertSame(LockType::Exclusive, $handle->getLockType());

        $handle->unlock();
        self::assertNull($handle->getLockType());

        $handle->unlock(); // Assert no-op.

        $handle->close();
    }

    public function testLockThenClose(): void
    {
        $path = Fixture::path() . "/lock";
        $handle = $this->driver->openFile($path, "c+");

        $handle->lock(LockType::Exclusive);

        $handle->close();
        self::assertNull($handle->getLockType());
    }

    public function testCloseReleasesLock(): void
    {
        $path = Fixture::path() . "/lock";
        $handle1 = $this->driver->openFile($path, "c+");
        $handle2 = $this->driver->openFile($path, "c+");

        $handle1->lock(LockType::Exclusive);
        $handle1->close();

        self::assertTrue($handle2->tryLock(LockType::Exclusive));

        $handle2->close();
    }

    public function testLockAfterClose(): void
    {
        $path = Fixture::path() . "/lock";
        $handle = $this->driver->openFile($path, "c+");
        $handle->close();

        $this->expectException(ClosedException::class);
        $handle->lock(LockType::Exclusive);
    }

    public function testUnlockAfterClose(): void
    {
        $path = Fixture::path() . "/lock";
        $handle = $this->driver->openFile($path, "c+");
        $handle->close();

        $this->expectException(ClosedException::class);
        $handle->unlock();
    }

    public function testTryLock(): void
    {
        $path = Fixture::path() . "/lock";
        $handle1 = $this->driver->openFile($path, "c+");
        $handle2 = $this->driver->openFile($path, "c+");

        self::assertTrue($handle1->tryLock(LockType::Exclusive));
        self::assertSame(LockType::Exclusive, $handle1->getLockType());

        self::assertFalse($handle2->tryLock(LockType::Exclusive));
        self::assertNull($handle2->getLockType());

        $handle1->unlock();
        self::assertNull($handle1->getLockType());

        self::assertTrue($handle2->tryLock(LockType::Shared));
        self::assertSame(LockType::Shared, $handle2->getLockType());

        self::assertTrue($handle1->tryLock(LockType::Shared));
        self::assertSame(LockType::Shared, $handle1->getLockType());

        self::assertFalse($handle1->tryLock(LockType::Exclusive));
        self::assertSame(LockType::Shared, $handle1->getLockType());

        $handle2->unlock();
        self::assertNull($handle2->getLockType());

        self::assertTrue($handle1->tryLock(LockType::Exclusive));
        self::assertSame(LockType::Exclusive, $handle1->getLockType());
    }

    abstract protected function createDriver(): File\FilesystemDriver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = $this->createDriver();
    }
}
