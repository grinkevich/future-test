<?php

declare(strict_types=1);

namespace Stan\Test\Console;

use Commando\Command;
use Stan\Test\Dto\RunConfig;
use Stan\Test\Services\DeviceExportService;

final class Application
{
    private readonly DeviceExportService $deviceExportService;

    public function __construct()
    {
        $this->deviceExportService = new DeviceExportService();
    }

    public function run(array $argv): int
    {
        $cmd = new Command($argv);

        $cmd->setHelp(<<<'TXT'
Third-party device CSV export processor.
Reads CSV under --input recursively, maps app names via var/appCodes.ini,
and writes normalized CSV to --output.

Examples:
  php bin/process.php -d
  php bin/process.php -i var/input -o var/output
  php bin/process.php -i var/input -o var/output -m -f
TXT
        );

        $cmd->option('i')
            ->aka('input')
            ->default('var/input')
            ->describedAs('Input directory');

        $cmd->option('o')
            ->aka('output')
            ->default('var/output')
            ->describedAs('Output directory');

        $cmd->option('e')
            ->aka('extensions')
            ->default('csv')
            ->describedAs('File extension filter: * or comma-separated (e.g. csv or csv,txt). Matched files are read as CSV; use this to ignore other types in a mixed directory.');

        $cmd->flag('m')
            ->aka('merge')
            ->boolean()
            ->describedAs('Write a single merged.csv instead of mirroring input paths (default: mirror one output CSV per input file).');

        $cmd->flag('d')
            ->aka('dry-run')
            ->boolean()
            ->describedAs('Validate input only; no output files');

        $cmd->flag('f')
            ->aka('force')
            ->boolean()
            ->describedAs('Continue after validation issues (non-interactive)');

        $cmd->parse();

        $merge = (bool) $cmd['m'];
        $keepFileNames = !$merge;
        $force = (bool) $cmd['f'];
        $dryRun = (bool) $cmd['d'];
        $input = (string) $cmd['i'];
        $output = (string) $cmd['o'];
        $extensions = (string) $cmd['e'];

        $config = new RunConfig($input, $output, $extensions, $keepFileNames, $dryRun, $force);

        return $this->deviceExportService->run($config);
    }
}
