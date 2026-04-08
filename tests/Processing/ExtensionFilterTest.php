<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Processing;

use PHPUnit\Framework\TestCase;
use Stan\Test\Support\Filesystem;

final class ExtensionFilterTest extends TestCase
{
    public function testStarMatchesAnyExtension(): void
    {
        $filesystem = new Filesystem('*');
        self::assertTrue($filesystem->matchesPath('/a/b/file.xml'));
        self::assertTrue($filesystem->matchesPath('/a/b/file.csv'));
    }

    public function testCsvOnly(): void
    {
        $filesystem = new Filesystem('csv');
        self::assertTrue($filesystem->matchesPath('/x/y/z.csv'));
        self::assertFalse($filesystem->matchesPath('/x/y/device-tokens.log'));
        self::assertFalse($filesystem->matchesPath('/x/y/z.xml'));
    }

    public function testCommaList(): void
    {
        $filesystem = new Filesystem('csv,log');
        self::assertTrue($filesystem->matchesPath('/x/y/z.csv'));
        self::assertTrue($filesystem->matchesPath('/x/y/device-tokens.log'));
        self::assertFalse($filesystem->matchesPath('/x/y/z.xml'));
    }

    public function testCommaListWithSpaces(): void
    {
        $filesystem = new Filesystem('csv, xml');
        self::assertTrue($filesystem->matchesPath('/a.csv'));
        self::assertTrue($filesystem->matchesPath('/b.xml'));
        self::assertFalse($filesystem->matchesPath('/c.bin'));
    }
}
