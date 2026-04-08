<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Processing;

use PHPUnit\Framework\TestCase;
use Stan\Test\Services\DeviceRowMapper;
use Stan\Test\Support\Csv\CsvInputValidator;
use Stan\Test\Tests\Support\TempWorkspace;

final class InputValidatorScenarioTest extends TestCase
{
    public function testValidFilePassesValidationWithNoErrors(): void
    {
        $base = TempWorkspace::make();
        $input = $base . '/in';
        mkdir($input, 0775, true);
        file_put_contents($input . '/ok.csv', <<<'CSV'
app,deviceToken,deviceTokenStatus,tags
Demo Magazine,tok,1,never_subscribed
CSV);
        $ini = $base . '/app.ini';
        file_put_contents($ini, <<<'INI'
[appcodes]
x = "Demo Magazine"
INI);

        try {
            $mapper = new DeviceRowMapper($ini);
            $report = new CsvInputValidator()->validate($input, 'csv', $mapper);
            self::assertFalse($report->hasBlockingFailures());
            self::assertSame(1, $report->filesScanned);
            self::assertSame(1, $report->rowsSeen);
        } finally {
            TempWorkspace::remove($base);
        }
    }

    public function testMissingRequiredColumnsSurfacesAsError(): void
    {
        $base = TempWorkspace::make();
        $input = $base . '/in';
        mkdir($input, 0775, true);
        file_put_contents($input . '/bad.csv', "app,deviceToken\nx,y\n");
        $ini = $base . '/app.ini';
        file_put_contents($ini, <<<'INI'
[appcodes]
x = "Demo Magazine"
INI);

        try {
            $mapper = new DeviceRowMapper($ini);
            $report = (new CsvInputValidator())->validate($input, 'csv', $mapper);
            self::assertTrue($report->hasBlockingFailures());
            self::assertGreaterThan(0, $report->errorCount);
            self::assertNotEmpty($report->sampleMessages);
        } finally {
            TempWorkspace::remove($base);
        }
    }

    public function testUnknownAppSurfacesAsWarning(): void
    {
        $base = TempWorkspace::make();
        $input = $base . '/in';
        mkdir($input, 0775, true);
        file_put_contents($input . '/u.csv', <<<'CSV'
app,deviceToken,deviceTokenStatus,tags
Unknown Publisher,tok,1,never_subscribed
CSV);
        $ini = $base . '/app.ini';
        file_put_contents($ini, "[appcodes]\nx = \"Demo Magazine\"\n");

        try {
            $mapper = new DeviceRowMapper($ini);
            $report = (new CsvInputValidator())->validate($input, 'csv', $mapper);
            self::assertFalse($report->hasBlockingFailures());
            self::assertGreaterThan(0, $report->warningCount);
        } finally {
            TempWorkspace::remove($base);
        }
    }

    public function testMissingIniSectionFailsWithError(): void
    {
        $base = TempWorkspace::make();
        $input = $base . '/in';
        mkdir($input, 0775, true);
        file_put_contents($input . '/ok.csv', <<<'CSV'
app,deviceToken,deviceTokenStatus,tags
Demo Magazine,tok,1,never_subscribed
CSV);
        $ini = $base . '/bad.ini';
        file_put_contents($ini, "[other]\nx=1\n");

        try {
            try {
                new DeviceRowMapper($ini);
                self::fail('Expected appCodes.ini load to fail');
            } catch (\Throwable $throwable) {
                self::assertNotEmpty($throwable->getMessage());
            }
        } finally {
            TempWorkspace::remove($base);
        }
    }
}
