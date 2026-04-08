<?php

declare(strict_types=1);

namespace Stan\Test\Services;

use League\Csv\CannotInsertRecord;
use League\Csv\Exception;
use League\Csv\Writer;
use RuntimeException;
use Stan\Test\Dto\ColumnSchema;
use Stan\Test\Dto\RunConfig;
use Stan\Test\Dto\RunSummary;
use Stan\Test\Dto\ValidationReport;
use Stan\Test\Support\Console\CliSupport;
use Stan\Test\Support\Csv\CsvInputValidator;
use Stan\Test\Support\Csv\CsvReader;
use Stan\Test\Support\Filesystem;
use Stan\Test\Support\Logging\ProcessingLogger;
use Throwable;

/**
 * Validates input (via {@see CsvInputValidator} → {@see ValidationReport}),
 * then runs export with {@see DeviceRowMapper} (logging via {@see ProcessingLogger::instance()}).
 */
final class DeviceExportService
{
    public const string MERGED_FILENAME = 'merged.csv';

    private readonly string $iniPath;

    private readonly CsvInputValidator $csvInputValidator;

    /**
     *
     */
    public function __construct()
    {
        $this->iniPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'var'.DIRECTORY_SEPARATOR.'appCodes.ini';
        $this->csvInputValidator = new CsvInputValidator();
    }

    /**
     * @param  RunConfig  $config
     * @return int
     */
    public function run(RunConfig $config): int
    {
        try {
            $mapper = new DeviceRowMapper($this->iniPath);
        } catch (Throwable $throwable) {
            $report = new ValidationReport();
            $report->addError('appCodes.ini: '.$throwable->getMessage());
            CliSupport::printValidationReport($report);

            return 1;
        }

        try {
            $report = $this->validateInputAndPrintReport($config, $mapper);

            if ($config->dryRun) {
                return $report->hasBlockingFailures() ? 1 : 0;
            }

            $this->ensureOutputDirectoryReadyForExport($config->outputDir);
            $this->assertCanContinueAfterValidationIssues($config, $report);

            return $this->executeExportAndPrintSummary($config, $mapper);
        } catch (Throwable $throwable) {
            CliSupport::writeStderr($throwable->getMessage());

            return 1;
        }
    }

    /**
     * @param  RunConfig  $config
     * @param  DeviceRowMapper  $mapper
     * @return ValidationReport
     */
    private function validateInputAndPrintReport(RunConfig $config, DeviceRowMapper $mapper): ValidationReport
    {
        $report = $this->csvInputValidator->validate($config->inputDir, $config->extensions, $mapper);
        CliSupport::printValidationReport($report);

        return $report;
    }

    /**
     * @throws Throwable from {@see Filesystem::ensureOutputDirEmptyOrCreatable} if the output directory cannot be used
     */
    private function ensureOutputDirectoryReadyForExport(string $outputDir): void
    {
        Filesystem::ensureOutputDirEmptyOrCreatable($outputDir);
    }

    /**
     * @throws RuntimeException when validation issues exist and the user must not proceed without choosing --force
     */
    private function assertCanContinueAfterValidationIssues(RunConfig $config, ValidationReport $report): void
    {
        if (!$report->hasAnyIssues()) {
            return;
        }

        if ($config->force) {
            CliSupport::writeStderr('Continuing due to --force.');

            return;
        }

        if (CliSupport::stdinIsTty()) {
            if (!CliSupport::confirmContinueAfterValidation()) {
                throw new RuntimeException('Aborted.');
            }

            return;
        }

        throw new RuntimeException(
            'Validation issues found (non-interactive). Re-run with --force after review, or fix input data.'
        );
    }

    /**
     * @param  RunConfig  $config
     * @param  DeviceRowMapper  $mapper
     * @return int
     * @throws CannotInsertRecord
     * @throws Exception
     */
    private function executeExportAndPrintSummary(RunConfig $config, DeviceRowMapper $mapper): int
    {
        $summary = $this->exportAllFiles($config, $mapper);

        CliSupport::writeStderr(sprintf(
            "Summary: \n - files_processed=%d \n - files_failed=%d \n - rows_written=%d \n - rows_skipped=%d \n - error_log=%s",
            $summary->filesProcessed,
            $summary->filesFailed,
            $summary->rowsWritten,
            $summary->rowsSkipped,
            ProcessingLogger::instance()->errorLogFilePath()
        ));

        return 0;
    }

    /**
     * @param  RunConfig  $config
     * @param  DeviceRowMapper  $mapper
     * @return RunSummary
     * @throws CannotInsertRecord
     * @throws Exception
     */
    private function exportAllFiles(RunConfig $config, DeviceRowMapper $mapper): RunSummary
    {
        $summary = new RunSummary();
        $files = new Filesystem($config->extensions)->listSourceFiles($config->inputDir);

        if ($config->keepFileNames) {
            $this->exportMirrored($files, $config, $mapper, $summary);
        } else {
            $this->exportMerged($files, $config, $mapper, $summary);
        }

        return $summary;
    }

    /**
     * @param  list<string>  $files
     */
    private function exportMirrored(
        array $files,
        RunConfig $config,
        DeviceRowMapper $transformer,
        RunSummary $summary,
    ): void {
        foreach ($files as $sourceFilePath) {
            ++$summary->filesScanned;

            try {
                $mirroredOutputPath = Filesystem::mirroredOutputPath($config->inputDir, $config->outputDir, $sourceFilePath);
                Filesystem::ensureParentDirectory($mirroredOutputPath);
                $this->writeMirroredFile($sourceFilePath, $mirroredOutputPath, $transformer, $summary);
                ++$summary->filesProcessed;
            } catch (Throwable $throwable) {
                ++$summary->filesFailed;
                ProcessingLogger::instance()->error('File processing failed', ['file' => $sourceFilePath, 'exception' => $throwable->getMessage()]);
            }
        }
    }

    /**
     * @param  string  $inputPath
     * @param  string  $outputPath
     * @param  DeviceRowMapper  $transformer
     * @param  RunSummary  $summary
     * @return void
     * @throws CannotInsertRecord
     * @throws Exception
     */
    private function writeMirroredFile(
        string $inputPath,
        string $outputPath,
        DeviceRowMapper $transformer,
        RunSummary $summary,
    ): void {
        $writer = $this->createWriterWithUtf8Bom($outputPath);
        $writer->insertOne(ColumnSchema::outputHeaderNames());

        $nextOutputRowId = 1;
        foreach (CsvReader::normalizedRows($inputPath) as $rowNumber => $normalizedRow) {
            $this->appendTransformedRow($normalizedRow, $rowNumber, $inputPath, $transformer, $writer, $summary, $nextOutputRowId);
        }
    }

    /**
     * League CSV does not prepend UTF-8 BOM on {@see Writer::insertOne}; write BOM bytes first (Excel-friendly).
     */
    private function createWriterWithUtf8Bom(string $outputFilePath): Writer
    {
        $handle = fopen($outputFilePath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open output file for writing: '.$outputFilePath);
        }

        fwrite($handle, "\xEF\xBB\xBF");
        $writer = Writer::from($handle);
        CsvReader::configureWriter($writer);

        return $writer;
    }

    private function appendTransformedRow(
        array $normalizedRow,
        int $rowNumber,
        string $sourcePath,
        DeviceRowMapper $transformer,
        Writer $writer,
        RunSummary $summary,
        int &$nextOutputRowId,
    ): void {
        try {
            $outputRow = $transformer->transform($normalizedRow, $nextOutputRowId, $sourcePath, $rowNumber);
            
            if ($outputRow === null) {
                ++$summary->rowsSkipped;

                return;
            }

            $line = array_map(fn(string $name) => $outputRow[$name] ?? '', ColumnSchema::outputHeaderNames());
            $writer->insertOne($line);
            ++$summary->rowsWritten;
            ++$nextOutputRowId;
        } catch (Throwable $throwable) {
            ++$summary->rowsSkipped;
            ProcessingLogger::instance()->error('Row skipped due to error', [
                'file' => $sourcePath,
                'row' => $rowNumber,
                'error' => $throwable->getMessage(),
            ]);
        }
    }

    /**
     * @param  list<string>  $files
     * @param  RunConfig  $config
     * @param  DeviceRowMapper  $transformer
     * @param  RunSummary  $summary
     * @throws CannotInsertRecord
     * @throws Exception
     */
    private function exportMerged(
        array $files,
        RunConfig $config,
        DeviceRowMapper $transformer,
        RunSummary $summary,
    ): void {
        $mergedOutputPath = rtrim($config->outputDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.self::MERGED_FILENAME;
        $writer = $this->createWriterWithUtf8Bom($mergedOutputPath);
        $writer->insertOne(ColumnSchema::outputHeaderNames());

        $nextOutputRowId = 1;

        foreach ($files as $sourceFilePath) {
            ++$summary->filesScanned;

            try {
                foreach (CsvReader::normalizedRows($sourceFilePath) as $rowNumber => $normalizedRow) {
                    $this->appendTransformedRow($normalizedRow, $rowNumber, $sourceFilePath, $transformer, $writer, $summary, $nextOutputRowId);
                }
                ++$summary->filesProcessed;
            } catch (Throwable $throwable) {
                ++$summary->filesFailed;
                ProcessingLogger::instance()->error('File processing failed', ['file' => $sourceFilePath, 'exception' => $throwable->getMessage()]);
            }
        }
    }
}
