<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Io;

use PHPUnit\Framework\TestCase;
use Stan\Test\Support\Csv\CsvReader;

final class CsvReaderTest extends TestCase
{
    public function testReadsRows(): void
    {
        $csvPath = $this->tempCsv(<<<'CSV'
app,deviceToken,deviceTokenStatus,tags
My App,abc123,1,never_subscribed
My App,def456,,expired_subscriber|has_downloaded_free_product
CSV);
        try {
            $rowsByNumber = [];
            foreach (CsvReader::normalizedRows($csvPath) as $rowNumber => $normalizedRow) {
                $rowsByNumber[$rowNumber] = $normalizedRow;
            }
            self::assertCount(2, $rowsByNumber);
            self::assertSame('abc123', $rowsByNumber[1]['deviceToken']);
            self::assertSame('expired_subscriber|has_downloaded_free_product', $rowsByNumber[2]['tags']);
        } finally {
            unlink($csvPath);
        }
    }

    public function testHeaderOnlyFails(): void
    {
        $csvPath = $this->tempCsv("app,deviceToken,deviceTokenStatus,tags\n");
        try {
            $this->expectException(\RuntimeException::class);
            iterator_to_array(CsvReader::normalizedRows($csvPath));
        } finally {
            unlink($csvPath);
        }
    }

    public function testMissingColumnFailsOnFirstRow(): void
    {
        $csvPath = $this->tempCsv("app,deviceToken\nx,y\n");
        try {
            $this->expectException(\RuntimeException::class);
            iterator_to_array(CsvReader::normalizedRows($csvPath));
        } finally {
            unlink($csvPath);
        }
    }

    private function tempCsv(string $body): string
    {
        $path = sys_get_temp_dir() . '/csvt_' . bin2hex(random_bytes(6)) . '.csv';
        file_put_contents($path, $body);

        return $path;
    }
}
