<?php

declare(strict_types=1);

namespace Stan\Test\Tests\Transform;

use PHPUnit\Framework\TestCase;
use Stan\Test\Services\DeviceRowMapper;

/**
 * Guards against regressions where declared tag tokens stop populating status columns (real-world export vocabulary).
 */
final class TagGroupDefinitionsContractTest extends TestCase
{
    private static string $emptyIni = '';

    public static function setUpBeforeClass(): void
    {
        self::$emptyIni = sys_get_temp_dir() . '/tag_definitions_contract.ini';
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

    public function testEverySubscriptionTokenAloneYieldsNonEmptySubscriptionColumn(): void
    {
        $mapper = $this->resolver();
        foreach (DeviceRowMapper::SUBSCRIPTION_PRIORITY as $tagToken) {
            [
                $subscriptionStatus,
                $freeProductStatus,
                $iapProductStatus,
                $filteredTags,
            ] = $mapper->resolveTags($tagToken);
            self::assertNotSame('', $subscriptionStatus, "subscription column must not be empty for token: {$tagToken}");
            self::assertSame([], $filteredTags, "token must not be filtered: {$tagToken}");
        }
    }

    public function testEveryFreeProductTokenAloneYieldsNonEmptyFreeColumn(): void
    {
        $mapper = $this->resolver();
        foreach (DeviceRowMapper::FREE_PRODUCT_PRIORITY as $tagToken) {
            [, $freeProductStatus, , $filteredTags] = $mapper->resolveTags($tagToken);
            self::assertNotSame('', $freeProductStatus, "free-product column must not be empty for token: {$tagToken}");
            self::assertSame([], $filteredTags, "token must not be filtered: {$tagToken}");
        }
    }

    public function testEveryIapTokenAloneYieldsNonEmptyIapColumn(): void
    {
        $mapper = $this->resolver();
        foreach (DeviceRowMapper::IAP_PRODUCT_PRIORITY as $tagToken) {
            [, , $iapProductStatus, $filteredTags] = $mapper->resolveTags($tagToken);
            self::assertNotSame('', $iapProductStatus, "IAP column must not be empty for token: {$tagToken}");
            self::assertSame([], $filteredTags, "token must not be filtered: {$tagToken}");
        }
    }

    public function testSubscriptionOnlyTokensDoNotFillFreeOrIapWhenExclusive(): void
    {
        $mapper = $this->resolver();
        $freeProductTagSet = array_fill_keys(DeviceRowMapper::FREE_PRODUCT_PRIORITY, true);
        $iapProductTagSet = array_fill_keys(DeviceRowMapper::IAP_PRODUCT_PRIORITY, true);
        foreach (DeviceRowMapper::SUBSCRIPTION_PRIORITY as $tagToken) {
            if (isset($freeProductTagSet[$tagToken]) || isset($iapProductTagSet[$tagToken])) {
                continue;
            }
            [, $freeColumnValue, $iapColumnValue, ] = $mapper->resolveTags($tagToken);
            self::assertSame('', $freeColumnValue, "exclusive subscription token should not set free column: {$tagToken}");
            self::assertSame('', $iapColumnValue, "exclusive subscription token should not set IAP column: {$tagToken}");
        }
    }

    public function testCompletelyUnknownTagStringProducesEmptyStatusesAndFilteredList(): void
    {
        $mapper = $this->resolver();
        [
            $subscriptionStatus,
            $freeProductStatus,
            $iapProductStatus,
            $filteredTags,
        ] = $mapper->resolveTags('totally_unknown_vendor_tag_999');
        self::assertSame('', $subscriptionStatus);
        self::assertSame('', $freeProductStatus);
        self::assertSame('', $iapProductStatus);
        self::assertSame(['totally_unknown_vendor_tag_999'], $filteredTags);
    }

    public function testMalformedBracketTagTreatedAsUnknown(): void
    {
        $mapper = $this->resolver();
        [
            $subscriptionStatus,
            $freeProductStatus,
            $iapProductStatus,
            $filteredTags,
        ] = $mapper->resolveTags('[never_subscribed]');
        self::assertSame('', $subscriptionStatus);
        self::assertSame('', $freeProductStatus);
        self::assertSame('', $iapProductStatus);
        self::assertNotSame([], $filteredTags);
    }
}
