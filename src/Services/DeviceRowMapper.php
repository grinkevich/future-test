<?php

declare(strict_types=1);

namespace Stan\Test\Services;

use Normalizer;
use RuntimeException;
use Stan\Test\Dto\ColumnSchema;
use Stan\Test\Dto\ValidationReport;
use Stan\Test\Support\Logging\ProcessingLogger;

/**
 * CSV→export row mapping (app INI, tags, contactable). Uses {@see ProcessingLogger::instance()} for INI/row diagnostics.
 */
final class DeviceRowMapper
{
    /** @var list<string> */
    public const array SUBSCRIPTION_PRIORITY = [
        'active_subscriber',
        'subscribed',
        'expired_subscriber',
        'never_subscribed',
        'subscription_unknown',
    ];

    /** @var list<string> */
    public const array FREE_PRODUCT_PRIORITY = [
        'downloaded_free_single_issue_while_active_sub',
        'downloaded_free_single_issue_while_expired_sub',
        'downloaded_free_single_issue_while_no_sub',
        'has_downloaded_free_product',
        'not_downloaded_free_product',
        'downloaded_free_product_unknown',
    ];

    /**
     * Per original spec, `not_downloaded_free_product` is also valid in this group.
     *
     * @var list<string>
     */
    public const array IAP_PRODUCT_PRIORITY = [
        'purchased_single_issue_while_active_sub',
        'purchased_single_issue_while_expired_sub',
        'purchased_single_issue_while_no_sub',
        'has_downloaded_iap_product',
        'not_downloaded_free_product',
        'downloaded_iap_product_unknown',
    ];

    /**
     * Result of {@see parseContactableStatus()}: clear non-contactable (trimmed empty or `0`).
     */
    public const string CONTACTABLE_PARSED_NON_CONTACTABLE = 'non_contactable';

    /** Clear contactable (trimmed value `1`). */
    public const string CONTACTABLE_PARSED_CONTACTABLE = 'contactable';

    /** Any other trimmed value: treat output as non-contactable and emit a warning. */
    public const string CONTACTABLE_PARSED_AMBIGUOUS = 'ambiguous';

    /** @var array<string, string> normalized display name => app code */
    private array $appLookup = [];

    /** @var array<string, true> */
    private array $appCollisionLogged = [];

    /** @var array<string, true> */
    private array $subscriptionSet;

    /** @var array<string, true> */
    private array $freeSet;

    /** @var array<string, true> */
    private array $iapSet;

    /** @var list<array{message: string, context: array<string, mixed>}> */
    private array $iniLoadDiagnostics = [];

    public function __construct(string $iniPath)
    {
        $this->loadAppCodes($iniPath);
        $this->subscriptionSet = array_fill_keys(self::SUBSCRIPTION_PRIORITY, true);
        $this->freeSet = array_fill_keys(self::FREE_PRODUCT_PRIORITY, true);
        $this->iapSet = array_fill_keys(self::IAP_PRODUCT_PRIORITY, true);

        $log = ProcessingLogger::instance();
        foreach ($this->iniLoadDiagnostics as $diagnostic) {
            $log->warning($diagnostic['message'], $diagnostic['context']);
        }
    }

    public function loadAppCodes(string $iniPath): void
    {
        if (!is_readable($iniPath)) {
            throw new RuntimeException("appCodes.ini not readable: {$iniPath}");
        }

        $data = parse_ini_file($iniPath, true, INI_SCANNER_RAW);
        if ($data === false) {
            throw new RuntimeException("Failed to parse appCodes.ini: {$iniPath}");
        }

        $section = $data['appcodes'] ?? null;
        if (!is_array($section)) {
            throw new RuntimeException('appCodes.ini must contain [appcodes] section');
        }

        foreach ($section as $appCode => $displayName) {
            $normalizedDisplayName = $this->normalizeDisplayName((string) $displayName);

            // Save issues happened during App Codes load
            if (isset($this->appLookup[$normalizedDisplayName]) && $this->appLookup[$normalizedDisplayName] !== $appCode) {
                $collisionKey = $normalizedDisplayName.'|'.$this->appLookup[$normalizedDisplayName].'|'.$appCode;
                if (!isset($this->appCollisionLogged[$collisionKey])) {
                    $this->iniLoadDiagnostics[] = [
                        'message' => 'Duplicate normalized display name in appCodes.ini',
                        'context' => [
                            'normalized' => $normalizedDisplayName,
                            'first_code' => $this->appLookup[$normalizedDisplayName],
                            'ignored_code' => $appCode,
                        ],
                    ];
                    $this->appCollisionLogged[$collisionKey] = true;
                }

                continue;
            }

            $this->appLookup[$normalizedDisplayName] = (string) $appCode;
        }
    }

    private function normalizeDisplayName(string $rawDisplayName): string
    {
        $trimmed = trim($rawDisplayName);
        if ($trimmed === '') {
            return '';
        }

        if (class_exists(Normalizer::class)) {
            $trimmed = Normalizer::normalize($trimmed) ?: $trimmed;
        }

        return mb_strtolower($trimmed, 'UTF-8');
    }

    /**
     * @param  list<array{message: string, context: array<string, mixed>}>  $iniDiagnostics
     */
    public static function mergeIniDiagnosticsIntoReport(ValidationReport $report, array $iniDiagnostics): void
    {
        foreach ($iniDiagnostics as $d) {
            $report->addWarning($d['message'].' '.json_encode($d['context'], JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>}>
     */
    public function iniLoadDiagnostics(): array
    {
        return $this->iniLoadDiagnostics;
    }

    public function appendRowIssuesToValidationReport(
        ValidationReport $report,
        array $normalizedInputRow,
        string $sourceFile,
        int $rowNumber,
    ): void {
        $result = $this->mapNormalizedRow($normalizedInputRow, 1, $sourceFile, $rowNumber);
        foreach ($result['diagnostics'] as $d) {
            $report->addWarning($d['message'].' '.json_encode($d['context'], JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * @return array{output: array<string, int|string>, diagnostics: list<array{level: string, message: string, context: array<string, mixed>}>}
     */
    private function mapNormalizedRow(
        array $normalizedInputRow,
        int $outputRowId,
        string $sourceFile,
        int $rowNumber,
    ): array {
        $diagnostics = [];
        $appDisplayName = $normalizedInputRow[ColumnSchema::INPUT_APP] ?? '';
        $deviceToken = $normalizedInputRow[ColumnSchema::INPUT_DEVICE_TOKEN] ?? '';
        $deviceTokenStatus = $normalizedInputRow[ColumnSchema::INPUT_DEVICE_TOKEN_STATUS] ?? '';
        $rawTags = $normalizedInputRow[ColumnSchema::INPUT_TAGS] ?? '';

        $contactableParsed = $this->parseContactableStatus($deviceTokenStatus);

        // Save issues during parsing: unknown contactable status
        if ($contactableParsed === self::CONTACTABLE_PARSED_AMBIGUOUS) {
            $diagnostics[] = [
                'level' => 'warning',
                'message' => 'Ambiguous deviceTokenStatus; treating as non-contactable',
                'context' => [
                    'file' => $sourceFile,
                    'row' => $rowNumber,
                    'value' => $deviceTokenStatus,
                ],
            ];
        }
        $contactable = $contactableParsed === self::CONTACTABLE_PARSED_CONTACTABLE ? 1 : 0;

        if (trim($appDisplayName) === '') {
            $appCode = '';
        } else {
            $resolvedAppCode = $this->lookupAppCode($appDisplayName);

            // Save issues during parsing: unknown display name
            if ($resolvedAppCode === null) {
                $diagnostics[] = [
                    'level' => 'warning',
                    'message' => 'Unknown app display name',
                    'context' => [
                        'file' => $sourceFile,
                        'row' => $rowNumber,
                        'app' => $appDisplayName,
                    ],
                ];
                $appCode = '';
            } else {
                $appCode = $resolvedAppCode;
            }
        }

        [
            $subscriptionStatus,
            $freeProductStatus,
            $iapProductStatus,
            $filteredTags,
        ] = $this->resolveTags($rawTags);

        // Save issues during parsing: unknown tags
        if ($filteredTags !== []) {
            $diagnostics[] = [
                'level' => 'debug',
                'message' => 'Filtered unrecognized tags',
                'context' => [
                    'file' => $sourceFile,
                    'row' => $rowNumber,
                    'filtered_sample' => array_slice($filteredTags, 0, 10),
                    'filtered_count' => count($filteredTags),
                ],
            ];
        }

        $output = [
            ColumnSchema::OUTPUT_ID => $outputRowId,
            ColumnSchema::OUTPUT_APP_CODE => $appCode,
            ColumnSchema::OUTPUT_DEVICE_ID => $deviceToken,
            ColumnSchema::OUTPUT_CONTACTABLE => $contactable,
            ColumnSchema::OUTPUT_SUBSCRIPTION_STATUS => $subscriptionStatus,
            ColumnSchema::OUTPUT_HAS_DOWNLOADED_FREE_PRODUCT_STATUS => $freeProductStatus,
            ColumnSchema::OUTPUT_HAS_DOWNLOADED_IAP_PRODUCT_STATUS => $iapProductStatus,
        ];

        return ['output' => $output, 'diagnostics' => $diagnostics];
    }

    /**
     * Classifies trimmed {@see ColumnSchema::INPUT_DEVICE_TOKEN_STATUS}: empty or `0` → non-contactable, `1` → contactable, else ambiguous.
     *
     * @return self::CONTACTABLE_PARSED_*
     */
    private function parseContactableStatus(string $rawDeviceTokenStatus): string
    {
        $trimmed = trim($rawDeviceTokenStatus);
        if ($trimmed === '' || $trimmed === '0') {
            return self::CONTACTABLE_PARSED_NON_CONTACTABLE;
        }
        if ($trimmed === '1') {
            return self::CONTACTABLE_PARSED_CONTACTABLE;
        }

        return self::CONTACTABLE_PARSED_AMBIGUOUS;
    }

    public function lookupAppCode(string $displayName): ?string
    {
        $normalizedDisplayName = $this->normalizeDisplayName($displayName);
        if ($normalizedDisplayName === '') {
            return null;
        }

        return $this->appLookup[$normalizedDisplayName] ?? null;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: list<string>}
     */
    public function resolveTags(string $rawTags): array
    {
        $parts = array_map('trim', explode('|', $rawTags));
        $subscriptionBucket = [];
        $freeBucket = [];
        $iapBucket = [];
        $filtered = [];

        foreach ($parts as $token) {
            if ($token === '') {
                continue;
            }

            $matched = false;
            if (isset($this->subscriptionSet[$token])) {
                $subscriptionBucket[] = $token;
                $matched = true;
            }
            if (isset($this->freeSet[$token])) {
                $freeBucket[] = $token;
                $matched = true;
            }
            if (isset($this->iapSet[$token])) {
                $iapBucket[] = $token;
                $matched = true;
            }

            if (!$matched) {
                $filtered[] = $token;
            }
        }

        return [
            $this->pickTagWinner($subscriptionBucket, self::SUBSCRIPTION_PRIORITY),
            $this->pickTagWinner($freeBucket, self::FREE_PRODUCT_PRIORITY),
            $this->pickTagWinner($iapBucket, self::IAP_PRODUCT_PRIORITY),
            $filtered,
        ];
    }

    /**
     * @param  list<string>  $bucket
     * @param  list<string>  $priority
     */
    private function pickTagWinner(array $bucket, array $priority): string
    {
        if ($bucket === []) {
            return '';
        }

        $seen = array_fill_keys($bucket, true);
        foreach ($priority as $candidate) {
            if (isset($seen[$candidate])) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * @param  array<string, string>  $normalizedInputRow
     * @return array<string, int|string>|null
     */
    public function transform(
        array $normalizedInputRow,
        int $outputRowId,
        string $sourceFile,
        int $rowNumber,
    ): ?array {
        $result = $this->mapNormalizedRow($normalizedInputRow, $outputRowId, $sourceFile, $rowNumber);
        $log = ProcessingLogger::instance();
        foreach ($result['diagnostics'] as $diagnostic) {
            if ($diagnostic['level'] === 'debug') {
                $log->debug($diagnostic['message'], $diagnostic['context']);
            } else {
                $log->warning($diagnostic['message'], $diagnostic['context']);
            }
        }

        return $result['output'];
    }
}
