<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Support;

use League\Csv\Reader;
use PHPUnit\Framework\Assert;
use Stan\Test\Dto\ColumnSchema;

/**
 * Parse UTF-8 BOM merged export files the same way downstream tools would.
 */
final class MergedCsvAssertions
{
    /**
     * @return list<array<string, string>>
     */
    public static function readDataRows(string $absolutePath): array
    {
        $raw = (string) file_get_contents($absolutePath);
        self::assertValidMergedFile($raw);

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $reader = Reader::fromString($raw);
        $reader->setHeaderOffset(0);

        return array_values(iterator_to_array($reader->getRecords(), false));
    }

    public static function assertValidMergedFile(string $raw): void
    {
        Assert::assertNotSame('', $raw, 'merged file is empty');
        Assert::assertStringStartsWith("\xEF\xBB\xBF", $raw, 'merged CSV must start with UTF-8 BOM');
    }

    /**
     * @param array<string, string> $row
     */
    public static function assertCoreColumnsPresent(array $row): void
    {
        foreach (ColumnSchema::outputHeaderNames() as $columnName) {
            Assert::assertArrayHasKey($columnName, $row, "missing output column: {$columnName}");
        }
    }
}
