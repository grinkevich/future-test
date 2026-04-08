<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Stan\Test\Dto\ColumnSchema;
use Stan\Test\Dto\RunConfig;
use Stan\Test\Services\DeviceExportService;
use Stan\Test\Tests\Support\MergedCsvAssertions;
use Stan\Test\Tests\Support\TempWorkspace;

/**
 * Default layout: one output CSV per input file, mirroring relative paths.
 */
final class MirroredExportOutputQualityTest extends TestCase
{
    public function testMirrorsTreeAndOutputRowsMatchTags(): void
    {
        $base = TempWorkspace::make();
        $input = $base . '/in';
        $output = $base . '/out';
        mkdir($input . '/2013/exports', 0775, true);
        mkdir($output, 0775, true);

        file_put_contents($input . '/2013/exports/tokens.csv', <<<'CSV'
app,deviceToken,deviceTokenStatus,tags
Mollie Makes,dev-1,1,never_subscribed|downloaded_free_single_issue_while_no_sub
Mollie Makes,dev-2,0,purchased_single_issue_while_no_sub
CSV);

        try {
            $runConfig = new RunConfig($input, $output, 'csv', true, false, true);
            $exportService = new DeviceExportService();
            self::assertSame(0, $exportService->run($runConfig));

            $mirrored = $output . '/2013/exports/tokens.csv';
            self::assertFileExists($mirrored);

            $dataRows = MergedCsvAssertions::readDataRows($mirrored);
            self::assertCount(2, $dataRows);
            MergedCsvAssertions::assertCoreColumnsPresent($dataRows[0]);

            self::assertSame('dev-1', $dataRows[0][ColumnSchema::OUTPUT_DEVICE_ID]);
            self::assertSame('never_subscribed', $dataRows[0][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('downloaded_free_single_issue_while_no_sub', $dataRows[0][ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);

            self::assertSame('dev-2', $dataRows[1][ColumnSchema::OUTPUT_DEVICE_ID]);
            self::assertSame('', $dataRows[1][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('purchased_single_issue_while_no_sub', $dataRows[1][ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);
        } finally {
            TempWorkspace::remove($base);
        }
    }
}
