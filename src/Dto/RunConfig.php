<?php

declare(strict_types=1);

namespace Stan\Test\Dto;

final readonly class RunConfig
{
    public function __construct(
        public string $inputDir,
        public string $outputDir,
        public string $extensions,
        public bool $keepFileNames,
        public bool $dryRun,
        public bool $force,
    ) {
    }
}
