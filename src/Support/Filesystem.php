<?php

declare(strict_types=1);

namespace Stan\Test\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Extension filtering, recursive file listing, output path mirroring, and output-directory safety.
 * Intentionally one place for filesystem helpers used by the export pipeline (KISS).
 */
final class Filesystem
{
    /** @var list<string> lowercase extensions without dot */
    private array $allowedExtensions;

    private bool $allExtensions;

    /**
     * @param  string  $extensionSpec
     */
    public function __construct(string $extensionSpec)
    {
        $spec = trim($extensionSpec);
        if ($spec === '' || $spec === '*') {
            $this->allExtensions = true;
            $this->allowedExtensions = [];

            return;
        }

        $this->allExtensions = false;
        $this->allowedExtensions = [];
        foreach (array_map('trim', explode(',', $spec)) as $extensionToken) {
            if ($extensionToken === '') {
                continue;
            }

            $this->allowedExtensions[] = mb_strtolower(ltrim($extensionToken, '.'));
        }
    }

    /**
     * Mirror input tree under output root (POSIX-style paths internally).
     */
    public static function mirroredOutputPath(string $inputRoot, string $outputRoot, string $inputFile): string
    {
        $inputRootRealPath = realpath($inputRoot);
        $inputFileRealPath = realpath($inputFile);
        if ($inputRootRealPath === false || $inputFileRealPath === false) {
            throw new RuntimeException('Cannot resolve paths for output mapping.');
        }

        $inputRootRealPath = str_replace('\\', '/', $inputRootRealPath);
        $inputFileRealPath = str_replace('\\', '/', $inputFileRealPath);
        $outputRootNormalized = rtrim(str_replace('\\', '/', $outputRoot), '/');

        if (!str_starts_with($inputFileRealPath, $inputRootRealPath)) {
            throw new RuntimeException('Input file is not under input root.');
        }

        $relativePath = substr($inputFileRealPath, strlen($inputRootRealPath));
        $relativePath = ltrim($relativePath, '/');

        return $outputRootNormalized.'/'.$relativePath;
    }

    /**
     * @param  string  $filePath
     * @return void
     */
    public static function ensureParentDirectory(string $filePath): void
    {
        $dir = dirname($filePath);
        if (is_dir($dir)) {
            return;
        }

        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Failed to create directory: '.$dir);
        }
    }

    /**
     * Ensures output directory is absent or empty before a write run.
     *
     * @throws RuntimeException if path exists and is not empty or not writable
     */
    public static function ensureOutputDirEmptyOrCreatable(string $outputDir): void
    {
        if (is_dir($outputDir)) {
            if (!self::isDirectoryEmpty($outputDir)) {
                throw new RuntimeException(
                    'Output directory is not empty. Delete or empty it before re-running: '.$outputDir
                );
            }

            if (!is_writable($outputDir)) {
                throw new RuntimeException('Output directory is not writable: '.$outputDir);
            }

            return;
        }

        if (file_exists($outputDir)) {
            throw new RuntimeException('Output path exists and is not a directory: '.$outputDir);
        }

        if (!@mkdir($outputDir, 0775, true) && !is_dir($outputDir)) {
            throw new RuntimeException('Failed to create output directory: '.$outputDir);
        }

        if (!is_writable($outputDir)) {
            throw new RuntimeException('Output directory is not writable: '.$outputDir);
        }
    }

    /**
     * @param  string  $dir
     * @return bool
     */
    private static function isDirectoryEmpty(string $dir): bool
    {
        $handle = opendir($dir);
        if ($handle === false) {
            return false;
        }

        try {
            while (($entry = readdir($handle)) !== false) {
                if ($entry === '.' || $entry === '..' || $entry === '.gitkeep') {
                    continue;
                }

                return false;
            }
        } finally {
            closedir($handle);
        }

        return true;
    }

    /**
     * @return list<string> sorted absolute paths under $inputRoot whose extension matches this instance
     */
    public function listSourceFiles(string $inputRoot): array
    {
        $root = realpath($inputRoot);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Input directory does not exist or is not a directory: '.$inputRoot);
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if (!$file->isFile()) {
                continue;
            }

            $absoluteFilePath = $file->getPathname();
            if ($this->matchesPath($absoluteFilePath)) {
                $files[] = $absoluteFilePath;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @param  string  $path
     * @return bool
     */
    public function matchesPath(string $path): bool
    {
        $ext = mb_strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($this->allExtensions) {
            return true;
        }

        return in_array($ext, $this->allowedExtensions, true);
    }
}
