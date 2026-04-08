<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Transform;

use PHPUnit\Framework\TestCase;
use Stan\Test\Services\DeviceRowMapper;

final class AppCodeMapperTest extends TestCase
{
    public function testMapsDisplayNameToCode(): void
    {
        $ini = sys_get_temp_dir() . '/acm_' . bin2hex(random_bytes(6)) . '.ini';
        file_put_contents($ini, <<<'INI'
[appcodes]
my-code = "Some Display Name"
INI);
        try {
            $mapper = new DeviceRowMapper($ini);
            self::assertSame('my-code', $mapper->lookupAppCode('Some Display Name'));
            self::assertSame('my-code', $mapper->lookupAppCode('  some display name  '));
        } finally {
            unlink($ini);
        }
    }
}
