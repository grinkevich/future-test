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
 * End-to-end merged.csv: asserts row-level status columns match real export tag combinations.
 */
final class MergedExportOutputQualityTest extends TestCase
{
    public function testMergedRowsReflectPipeSeparatedExportTags(): void
    {
        $base = TempWorkspace::make();
        $input = $base . '/in';
        $output = $base . '/out';
        mkdir($input . '/batch', 0775, true);
        mkdir($output, 0775, true);

        file_put_contents($input . '/batch/devices.csv', <<<'CSV'
app,deviceToken,deviceTokenStatus,tags
Mollie Makes,row-sub,1,never_subscribed
Mollie Makes,row-free,0,downloaded_free_single_issue_while_no_sub
Mollie Makes,row-iap,1,purchased_single_issue_while_expired_sub
Mollie Makes,row-all,1,active_subscriber|downloaded_free_single_issue_while_active_sub|purchased_single_issue_while_active_sub
Mollie Makes,row-empty-tags,1,
Mollie Makes,row-unknown,0,vendor_completely_unknown_tag
Mollie Makes,row-bad-bracket,0,[never_subscribed]
CSV);

        try {
            $runConfig = new RunConfig($input, $output, 'csv', false, false, true);
            $exportService = new DeviceExportService();
            self::assertSame(0, $exportService->run($runConfig));

            $merged = $output . '/' . DeviceExportService::MERGED_FILENAME;
            $dataRows = MergedCsvAssertions::readDataRows($merged);
            self::assertCount(7, $dataRows);

            $rowsByDeviceId = [];
            foreach ($dataRows as $outputRow) {
                MergedCsvAssertions::assertCoreColumnsPresent($outputRow);
                $rowsByDeviceId[$outputRow[ColumnSchema::OUTPUT_DEVICE_ID]] = $outputRow;
            }

            self::assertSame('never_subscribed', $rowsByDeviceId['row-sub'][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-sub'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-sub'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);

            self::assertSame('', $rowsByDeviceId['row-free'][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('downloaded_free_single_issue_while_no_sub', $rowsByDeviceId['row-free'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-free'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);

            self::assertSame('', $rowsByDeviceId['row-iap'][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-iap'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);
            self::assertSame('purchased_single_issue_while_expired_sub', $rowsByDeviceId['row-iap'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);

            self::assertSame('active_subscriber', $rowsByDeviceId['row-all'][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('downloaded_free_single_issue_while_active_sub', $rowsByDeviceId['row-all'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);
            self::assertSame('purchased_single_issue_while_active_sub', $rowsByDeviceId['row-all'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);

            self::assertSame('', $rowsByDeviceId['row-empty-tags'][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-empty-tags'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-empty-tags'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);

            self::assertSame('', $rowsByDeviceId['row-unknown'][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-unknown'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);
            self::assertSame('', $rowsByDeviceId['row-unknown'][ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);

            self::assertSame('', $rowsByDeviceId['row-bad-bracket'][ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
        } finally {
            TempWorkspace::remove($base);
        }
    }
}
