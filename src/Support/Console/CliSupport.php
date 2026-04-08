<?php

declare(strict_types=1);

namespace Stan\Test\Support\Console;

use Stan\Test\Dto\ValidationReport;

/**
 * All user-facing CLI output and interactive prompts (stderr + stdin).
 * Application code should use these helpers instead of calling {@see fwrite} on `STDERR` directly.
 */
final class CliSupport
{
    public static function stdinIsTty(): bool
    {
        if (function_exists('stream_isatty')) {
            return stream_isatty(STDIN);
        }

        return false;
    }

    public static function confirmContinueAfterValidation(): bool
    {
        self::writeStderr('Validation issues found. Continue anyway? [y/N]: ', false);
        $line = fgets(STDIN);
        if ($line === false) {
            return false;
        }

        return strtolower(trim($line)) === 'y';
    }

    /**
     * @param  bool  $appendNewline  When true (default), appends {@see PHP_EOL}. Set false for prompts
     *                               that should stay on the same line before stdin is read.
     */
    public static function writeStderr(string $text, bool $appendNewline = true): void
    {
        fwrite(STDERR, $text.($appendNewline ? PHP_EOL : ''));
    }

    public static function printValidationReport(ValidationReport $report): void
    {
        self::writeStderr(sprintf(
            'Validation summary: files_scanned=%d rows_seen=%d warnings=%d errors=%d',
            $report->filesScanned,
            $report->rowsSeen,
            $report->warningCount,
            $report->errorCount
        ));

        foreach ($report->sampleMessages as $sampleLine) {
            self::writeStderr(' - '.$sampleLine);
        }
    }
}
