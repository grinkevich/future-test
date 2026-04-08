<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Stan\Test\Dto\ColumnSchema;
use Stan\Test\Support\Filesystem;
use Stan\Test\Dto\RunConfig;
use Stan\Test\Services\DeviceExportService;
use Stan\Test\Tests\Support\MergedCsvAssertions;
use Stan\Test\Tests\Support\TempWorkspace;

final class ExportPipelineTest extends TestCase
{
    public function testMergedExportProducesUtf8BomCsv(): void
    {
        $base = TempWorkspace::make();
        $input = $base . '/in';
        $output = $base . '/out';
        mkdir($input, 0775, true);
        mkdir($output, 0775, true);

        file_put_contents($input . '/sample.csv', <<<'CSV'
app,deviceToken,deviceTokenStatus,tags
Mollie Makes,tok1,1,active_subscriber
Mollie Makes,tok2,0,never_subscribed
CSV);

        try {
            $runConfig = new RunConfig($input, $output, 'csv', false, false, true);
            $exportService = new DeviceExportService();
            self::assertSame(0, $exportService->run($runConfig));

            $merged = $output . '/' . DeviceExportService::MERGED_FILENAME;
            $rows = MergedCsvAssertions::readDataRows($merged);
            self::assertCount(2, $rows);

            self::assertSame('tok1', $rows[0][ColumnSchema::OUTPUT_DEVICE_ID]);
            self::assertSame('mollie-makes', $rows[0][ColumnSchema::OUTPUT_APP_CODE]);
            self::assertSame('active_subscriber', $rows[0][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            MergedCsvAssertions::assertCoreColumnsPresent($rows[0]);

            self::assertSame('tok2', $rows[1][ColumnSchema::OUTPUT_DEVICE_ID]);
            self::assertSame('never_subscribed', $rows[1][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
        } finally {
            TempWorkspace::remove($base);
        }
    }

    public function testListSourceFilesFindsCsvRecursively(): void
    {
        $base = sys_get_temp_dir() . '/fe_' . bin2hex(random_bytes(6));
        mkdir($base . '/a/b', 0775, true);
        touch($base . '/a/b/x.csv');

        try {
            $list = new Filesystem('csv')->listSourceFiles($base);
            self::assertCount(1, $list);
            self::assertStringEndsWith('x.csv', $list[0]);
        } finally {
            unlink($base . '/a/b/x.csv');
            rmdir($base . '/a/b');
            rmdir($base . '/a');
            rmdir($base);
        }
    }
}
