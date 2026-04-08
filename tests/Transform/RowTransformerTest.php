<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Transform;

use PHPUnit\Framework\TestCase;
use Stan\Test\Dto\ColumnSchema;
use Stan\Test\Services\DeviceRowMapper;

final class RowTransformerTest extends TestCase
{
    public function testProducesExpectedColumns(): void
    {
        $ini = sys_get_temp_dir() . '/rt_' . bin2hex(random_bytes(6)) . '.ini';
        file_put_contents($ini, <<<'INI'
[appcodes]
the-code = "Hello App"
INI);
        try {
            $mapper = new DeviceRowMapper($ini);
            $normalizedInputRow = [
                'app' => 'Hello App',
                'deviceToken' => 'T1',
                'deviceTokenStatus' => '1',
                'tags' => 'never_subscribed',
            ];
            $outputRow = $mapper->transform($normalizedInputRow, 42, '/x.csv', 1);
            self::assertNotNull($outputRow);
            self::assertSame(42, $outputRow[ColumnSchema::OUTPUT_ID]);
            self::assertSame('the-code', $outputRow[ColumnSchema::OUTPUT_APP_CODE]);
            self::assertSame('T1', $outputRow[ColumnSchema::OUTPUT_DEVICE_ID]);
            self::assertSame(1, $outputRow[ColumnSchema::OUTPUT_CONTACTABLE]);
            self::assertSame('never_subscribed', $outputRow[ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS]);
        } finally {
            unlink($ini);
        }
    }

    public function testExtremelyLongAppStringStillMapsOrEmpties(): void
    {
        $ini = sys_get_temp_dir() . '/rt2_' . bin2hex(random_bytes(6)) . '.ini';
        file_put_contents($ini, "[appcodes]\nx = \"Short\"\n");
        try {
            $mapper = new DeviceRowMapper($ini);
            $longAppDisplayName = str_repeat('A', 10000);
            $normalizedInputRow = [
                'app' => $longAppDisplayName,
                'deviceToken' => 't',
                'deviceTokenStatus' => '0',
                'tags' => 'subscription_unknown',
            ];
            $outputRow = $mapper->transform($normalizedInputRow, 1, '/f.csv', 1);
            self::assertSame('', $outputRow[ColumnSchema::OUTPUT_APP_CODE]);
        } finally {
            unlink($ini);
        }
    }
}
