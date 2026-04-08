<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Support;

/**
 * Random temp directory for integration tests; always destroy in finally.
 */
final class TempWorkspace
{
    public static function make(): string
    {
        return sys_get_temp_dir() . '/xtest_' . bin2hex(random_bytes(8));
    }

    public static function remove(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $recursiveIterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($recursiveIterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($dir);
    }
}
