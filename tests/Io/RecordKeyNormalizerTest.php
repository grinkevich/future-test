<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Io;

use PHPUnit\Framework\TestCase;
use Stan\Test\Support\Csv\CsvReader;

final class RecordKeyNormalizerTest extends TestCase
{
    public function testNormalizesMixedCaseHeaders(): void
    {
        $row = ['APP' => 'X', 'DeviceToken' => 'abc', 'DEVICETOKENSTATUS' => '1', 'Tags' => ''];
        $normalizedRow = CsvReader::normalizeRowKeys($row);
        self::assertTrue(CsvReader::hasAllRequiredKeys($normalizedRow));
        self::assertSame('X', $normalizedRow['app']);
        self::assertSame('abc', $normalizedRow['deviceToken']);
    }

    public function testFormulaInjectionCellPreservedAsString(): void
    {
        $row = ['app' => 'x', 'deviceToken' => '=cmd|bad', 'deviceTokenStatus' => '0', 'tags' => ''];
        $normalizedRow = CsvReader::normalizeRowKeys($row);
        self::assertSame('=cmd|bad', $normalizedRow['deviceToken']);
    }
}
