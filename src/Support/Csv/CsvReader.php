<?php

declare(strict_types=1);

namespace Stan\Test\Support\Csv;

use Generator;
use League\Csv\Exception;
use League\Csv\Reader;
use League\Csv\UnavailableStream;
use League\Csv\Writer;
use RuntimeException;
use Stan\Test\Dto\ColumnSchema;

/**
 * Streams third-party CSV rows with case-insensitive header mapping to canonical keys.
 *
 * **Memory:** Uses League CSV {@see Reader} on a real file path (`SplFileObject` under the hood).
 * {@see Reader::getRecords()} is iterator-based: one record is materialized at a time, not the
 * whole file. Peak memory scales with the widest row (and parser buffers), not with total file size.
 *
 * **Consumption:** Use {@see normalizedRows()} in a `foreach` (generator: one row in memory at a time).
 *
 * **Write path:** Callers should use {@see Writer} on an open file handle and append rows in the
 * same loop (see {@see DeviceExportService}) — no need to hold the full output in RAM.
 */
final class CsvReader
{
    /** @var array<string, string> */
    private const array HEADER_ALIASES = [
        'app' => ColumnSchema::INPUT_APP,
        'devicetoken' => ColumnSchema::INPUT_DEVICE_TOKEN,
        'devicetokenstatus' => ColumnSchema::INPUT_DEVICE_TOKEN_STATUS,
        'tags' => ColumnSchema::INPUT_TAGS,
    ];

    /**
     * Yields one normalised data row at a time (1-based row index as key). Validates header/columns
     * on the first row; throws if the file is empty or header-only after iteration completes.
     *
     * @param  string  $absolutePath
     * @return Generator<int, array<string, string>>
     * @throws Exception
     * @throws UnavailableStream
     */
    public static function normalizedRows(string $absolutePath): Generator
    {
        $reader = Reader::from($absolutePath, 'r');
        self::configureReader($reader);
        $reader->setHeaderOffset(0);

        $rowNum = 0;
        foreach ($reader->getRecords() as $record) {
            ++$rowNum;
            $normalizedRow = self::normalizeRowKeys($record);
            if (!self::hasAllRequiredKeys($normalizedRow)) {
                throw new RuntimeException(
                    'Missing required columns (need app, deviceToken, deviceTokenStatus, tags): '.$absolutePath
                );
            }

            yield $rowNum => $normalizedRow;
        }

        if ($rowNum === 0) {
            throw new RuntimeException('CSV has no data rows (empty or header only): '.$absolutePath);
        }
    }

    public static function configureReader(Reader $reader): void
    {
        $reader->setEscape('');
    }

    /**
     * @param  array<string|int, mixed>  $record
     * @return array<string, string>
     */
    public static function normalizeRowKeys(array $record): array
    {
        $normalizedRow = [];
        foreach ($record as $key => $value) {
            $normalizedHeaderKey = is_string($key) ? mb_strtolower(trim($key)) : (string) $key;
            if (isset(self::HEADER_ALIASES[$normalizedHeaderKey])) {
                $normalizedRow[self::HEADER_ALIASES[$normalizedHeaderKey]] = self::stringifyCell($value);
            }
        }

        return $normalizedRow;
    }

    private static function stringifyCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_string($value)) {
            $cellText = $value;
        } elseif (is_scalar($value)) {
            $cellText = (string) $value;
        } else {
            return '';
        }

        if ($cellText !== '' && !mb_check_encoding($cellText, 'UTF-8')) {
            $repairedUtf8 = mb_convert_encoding($cellText, 'UTF-8', 'UTF-8');

            return $repairedUtf8 !== false ? $repairedUtf8 : '';
        }

        return $cellText;
    }

    /** @param  array<string, string>  $normalizedRow */
    public static function hasAllRequiredKeys(array $normalizedRow): bool
    {
        return array_all([
            ColumnSchema::INPUT_APP,
            ColumnSchema::INPUT_DEVICE_TOKEN,
            ColumnSchema::INPUT_DEVICE_TOKEN_STATUS,
            ColumnSchema::INPUT_TAGS,
        ], fn($requiredColumnKey) => array_key_exists($requiredColumnKey, $normalizedRow));

    }

    public static function configureWriter(Writer $writer): void
    {
        $writer->setEscape('');
    }
}
