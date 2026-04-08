<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Processing;

use PHPUnit\Framework\TestCase;
use Stan\Test\Support\Filesystem;

final class OutputDirectoryGuardTest extends TestCase
{
    public function testCreatesMissingDirectory(): void
    {
        $base = sys_get_temp_dir() . '/csvproc_test_' . bin2hex(random_bytes(4));
        self::assertDirectoryDoesNotExist($base);

        try {
            Filesystem::ensureOutputDirEmptyOrCreatable($base);
            self::assertDirectoryExists($base);
            self::assertTrue(is_writable($base));
        } finally {
            @rmdir($base);
        }
    }

    public function testRejectsNonEmptyDirectory(): void
    {
        $base = sys_get_temp_dir() . '/csvproc_test_' . bin2hex(random_bytes(4));
        mkdir($base, 0775, true);
        file_put_contents($base . '/x.txt', 'x');

        try {
            Filesystem::ensureOutputDirEmptyOrCreatable($base);
            self::fail('Expected exception');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('not empty', $exception->getMessage());
        } finally {
            unlink($base . '/x.txt');
            @rmdir($base);
        }
    }

    public function testAllowsEmptyExistingDirectory(): void
    {
        $base = sys_get_temp_dir() . '/csvproc_test_' . bin2hex(random_bytes(4));
        mkdir($base, 0775, true);

        try {
            Filesystem::ensureOutputDirEmptyOrCreatable($base);
            self::assertDirectoryExists($base);
        } finally {
            @rmdir($base);
        }
    }
}
