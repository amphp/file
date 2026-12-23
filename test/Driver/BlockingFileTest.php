<?php declare(strict_types=1);

namespace Amp\File\Test\Driver;

use Amp\ByteStream\ClosedException;
use Amp\File;
use Amp\File\Driver\BlockingFilesystemDriver;
use Amp\File\Test\FileTest;
use Amp\File\Test\Fixture;

class BlockingFileTest extends FileTest
{
    protected function createDriver(): File\FilesystemDriver
    {
        return new BlockingFilesystemDriver;
    }

    public function testUseAfterDestruct(): void
    {
        $handle = $this->driver->openFile(Fixture::path() . "/write", "c+");
        $handle->__destruct();

        $this->expectException(ClosedException::class);
        $handle->seek(0);
    }
}
