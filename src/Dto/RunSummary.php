<?php

declare(strict_types=1);

namespace Stan\Test\Dto;

final class RunSummary
{
    public int $filesScanned = 0;

    public int $filesProcessed = 0;

    public int $filesFailed = 0;

    public int $rowsWritten = 0;

    public int $rowsSkipped = 0;
}
