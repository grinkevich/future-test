<?php

declare(strict_types=1);

namespace Stan\Test\Dto;

/**
 * Input CSV headers (matched case-insensitively) and normalised output column names.
 */
final class ColumnSchema
{
    public const string INPUT_APP = 'app';

    public const string INPUT_TAGS = 'tags';

    public const string INPUT_DEVICE_TOKEN = 'deviceToken';

    public const string INPUT_DEVICE_TOKEN_STATUS = 'deviceTokenStatus';

    public const string OUTPUT_ID = 'id';

    public const string OUTPUT_APP_CODE = 'appCode';

    public const string OUTPUT_DEVICE_ID = 'deviceId';

    public const string OUTPUT_CONTACTABLE = 'contactable';

    public const string OUTPUT_SUBSCRIPTION_STATUS = 'subscription_status';

    public const string OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS = 'has_downloaded_iap_product_status';

    public const string OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS = 'has_downloaded_free_product_status';

    /** @return list<string> */
    public static function outputHeaderNames(): array
    {
        return [
            self::OUTPUT_ID,
            self::OUTPUT_APP_CODE,
            self::OUTPUT_DEVICE_ID,
            self::OUTPUT_CONTACTABLE,
            self::OUTPUT_SUBSCRIPTION_STATUS,
            self::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS,
            self::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS,
        ];
    }
}
