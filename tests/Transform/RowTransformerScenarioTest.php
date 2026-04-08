<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Transform;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stan\Test\Dto\ColumnSchema;
use Stan\Test\Services\DeviceRowMapper;

/**
 * Row-level expectations aligned with third-party export tag strings (pipe-separated).
 */
final class RowTransformerScenarioTest extends TestCase
{
    private string $iniPath = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->iniPath = sys_get_temp_dir() . '/rts_' . bin2hex(random_bytes(8)) . '.ini';
        file_put_contents($this->iniPath, <<<'INI'
[appcodes]
demo-app = "Demo Magazine"
INI);
    }

    protected function tearDown(): void
    {
        if ($this->iniPath !== '' && is_file($this->iniPath)) {
            unlink($this->iniPath);
        }
        parent::tearDown();
    }

    public static function scenarioProvider(): \Generator
    {
        yield 'subscription only' => [
            'never_subscribed',
            'never_subscribed',
            '',
            '',
        ];

        yield 'free export tag only' => [
            'downloaded_free_single_issue_while_no_sub',
            '',
            'downloaded_free_single_issue_while_no_sub',
            '',
        ];

        yield 'IAP export tag only' => [
            'purchased_single_issue_while_active_sub',
            '',
            '',
            'purchased_single_issue_while_active_sub',
        ];

        yield 'full pipe-separated export row' => [
            'never_subscribed|downloaded_free_single_issue_while_no_sub|purchased_single_issue_while_no_sub',
            'never_subscribed',
            'downloaded_free_single_issue_while_no_sub',
            'purchased_single_issue_while_no_sub',
        ];

        yield 'empty tags' => [
            '',
            '',
            '',
            '',
        ];

        yield 'unknown tags only' => [
            'vendor_unknown_status_xyz',
            '',
            '',
            '',
        ];
    }

    #[DataProvider('scenarioProvider')]
    public function testTagScenariosMatchExpectedStatusColumns(
        string $tags,
        string $expectedSubscriptionStatus,
        string $expectedFreeProductStatus,
        string $expectedIapProductStatus,
    ): void {
        $mapper = new DeviceRowMapper($this->iniPath);
        $normalizedInputRow = [
            'app' => 'Demo Magazine',
            'deviceToken' => 'DEVTOKEN1',
            'deviceTokenStatus' => '1',
            'tags' => $tags,
        ];
        $outputRow = $mapper->transform($normalizedInputRow, 1, '/tmp/sample.csv', 1);
        self::assertNotNull($outputRow);
        self::assertSame('demo-app', $outputRow[ColumnSchema::OUTPUT_APP_CODE]);
        self::assertSame($expectedSubscriptionStatus, $outputRow[ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
        self::assertSame($expectedFreeProductStatus, $outputRow[ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS]);
        self::assertSame($expectedIapProductStatus, $outputRow[ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS]);
    }

    public function testUnknownAppProducesEmptyAppCode(): void
    {
        $mapper = new DeviceRowMapper($this->iniPath);
        $outputRow = $mapper->transform([
            'app' => 'No Such Publisher Title',
            'deviceToken' => 'x',
            'deviceTokenStatus' => '0',
            'tags' => 'never_subscribed',
        ], 1, '/f.csv', 1);
        self::assertNotNull($outputRow);
        self::assertSame('', $outputRow[ColumnSchema::OUTPUT_APP_CODE]);
        self::assertSame('never_subscribed', $outputRow[ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
    }

    public function testAmbiguousDeviceTokenStatusStillProducesRow(): void
    {
        $mapper = new DeviceRowMapper($this->iniPath);
        $outputRow = $mapper->transform([
            'app' => 'Demo Magazine',
            'deviceToken' => 'x',
            'deviceTokenStatus' => 'maybe',
            'tags' => 'active_subscriber',
        ], 1, '/f.csv', 1);
        self::assertNotNull($outputRow);
        self::assertSame(0, $outputRow[ColumnSchema::OUTPUT_CONTACTABLE]);
        self::assertSame('active_subscriber', $outputRow[ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
    }
}
