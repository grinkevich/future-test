<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Transform;

use PHPUnit\Framework\TestCase;
use Stan\Test\Services\DeviceRowMapper;

final class TagGroupResolverTest extends TestCase
{
    private static string $emptyIni = '';

    public static function setUpBeforeClass(): void
    {
        self::$emptyIni = sys_get_temp_dir() . '/tag_resolver_contract.ini';
        file_put_contents(self::$emptyIni, "[appcodes]\n");
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$emptyIni !== '' && is_file(self::$emptyIni)) {
            unlink(self::$emptyIni);
        }
    }

    private function resolver(): DeviceRowMapper
    {
        return new DeviceRowMapper(self::$emptyIni);
    }

    public function testPicksHighestPriorityInSubscriptionGroup(): void
    {
        $mapper = $this->resolver();
        [
            $subscriptionStatus,
            $freeProductStatus,
            $iapProductStatus,
            $filteredTags,
        ] = $mapper->resolveTags('never_subscribed|active_subscriber');
        self::assertSame('active_subscriber', $subscriptionStatus);
        self::assertSame('', $freeProductStatus);
        self::assertSame('', $iapProductStatus);
        self::assertSame([], $filteredTags);
    }

    public function testOverlapTokenGoesToBothFreeAndIapWhenInBothLists(): void
    {
        $mapper = $this->resolver();
        [
            $subscriptionStatus,
            $freeProductStatus,
            $iapProductStatus,
            $filteredTags,
        ] = $mapper->resolveTags('not_downloaded_free_product');
        self::assertSame('', $subscriptionStatus);
        self::assertSame('not_downloaded_free_product', $freeProductStatus);
        self::assertSame('not_downloaded_free_product', $iapProductStatus);
        self::assertSame([], $filteredTags);
    }

    public function testUnknownTagsCollected(): void
    {
        $mapper = $this->resolver();
        [$subscriptionStatus, , , $filteredTags] = $mapper->resolveTags('active_subscriber|weird_unknown_tag');
        self::assertSame('active_subscriber', $subscriptionStatus);
        self::assertSame(['weird_unknown_tag'], $filteredTags);
    }

    public function testPipeBombManySegments(): void
    {
        $mapper = $this->resolver();
        $pipeSeparatedTags = implode('|', array_fill(0, 500, 'never_subscribed'));
        [$subscriptionStatus, , , $filteredTags] = $mapper->resolveTags($pipeSeparatedTags);
        self::assertSame('never_subscribed', $subscriptionStatus);
        self::assertSame([], $filteredTags);
    }

    public function testExportStyleTagsFillFreeAndIapColumns(): void
    {
        $mapper = $this->resolver();
        [
            $subscriptionStatus,
            $freeProductStatus,
            $iapProductStatus,
            $filteredTags,
        ] = $mapper->resolveTags(
            'never_subscribed|downloaded_free_single_issue_while_no_sub|purchased_single_issue_while_no_sub'
        );
        self::assertSame('never_subscribed', $subscriptionStatus);
        self::assertSame('downloaded_free_single_issue_while_no_sub', $freeProductStatus);
        self::assertSame('purchased_single_issue_while_no_sub', $iapProductStatus);
        self::assertSame([], $filteredTags);
    }
}
