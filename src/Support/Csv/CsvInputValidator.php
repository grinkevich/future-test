<?php

declare(strict_types=1);

namespace Stan\Test\Support\Csv;

use Stan\Test\Dto\ValidationReport;
use Stan\Test\Services\DeviceRowMapper;
use Stan\Test\Support\Filesystem;
use Throwable;

/**
 * Full pass over input CSV files to populate a {@see ValidationReport} (dry-run / preflight).
 */
final class CsvInputValidator
{
    public function validate(string $inputRoot, string $extensionSpec, DeviceRowMapper $mapper): ValidationReport
    {
        $report = new ValidationReport();

        DeviceRowMapper::mergeIniDiagnosticsIntoReport($report, $mapper->iniLoadDiagnostics());

        try {
            $files = new Filesystem($extensionSpec)->listSourceFiles($inputRoot);
        } catch (Throwable $throwable) {
            $report->addError($throwable->getMessage());

            return $report;
        }

        foreach ($files as $sourceFilePath) {
            ++$report->filesScanned;
            $this->validateOneSourceFile($sourceFilePath, $mapper, $report);
        }

        return $report;
    }

    private function validateOneSourceFile(string $sourceFilePath, DeviceRowMapper $mapper, ValidationReport $report): void
    {
        try {
            foreach (CsvReader::normalizedRows($sourceFilePath) as $rowNumber => $normalizedRow) {
                $this->validateOneRow($normalizedRow, $rowNumber, $sourceFilePath, $mapper, $report);
            }
        } catch (Throwable $throwable) {
            $report->addError($sourceFilePath.': '.$throwable->getMessage());
        }
    }

    private function validateOneRow(
        array $normalizedRow,
        int $rowNumber,
        string $sourceFilePath,
        DeviceRowMapper $mapper,
        ValidationReport $report,
    ): void {
        ++$report->rowsSeen;

        try {
            $mapper->appendRowIssuesToValidationReport($report, $normalizedRow, $sourceFilePath, $rowNumber);
        } catch (Throwable $throwable) {
            $report->addError($sourceFilePath.':'.$rowNumber.' '.$throwable->getMessage());
        }
    }
}
