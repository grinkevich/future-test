<?php

declare(strict_types=1);

namespace Stan\Test\Dto;

/**
 * Preflight validation summary: counts and sample messages (in-memory only; not a logger).
 */
final class ValidationReport
{
    public int $filesScanned = 0;

    public int $rowsSeen = 0;

    public int $warningCount = 0;

    public int $errorCount = 0;

    /** @var list<string> */
    public array $sampleMessages = [];

    public function addWarning(string $message): void
    {
        ++$this->warningCount;
        $this->pushSample($message);
    }

    private function pushSample(string $message): void
    {
        if (count($this->sampleMessages) < 20) {
            $this->sampleMessages[] = $message;
        }
    }

    public function addError(string $message): void
    {
        ++$this->errorCount;
        $this->pushSample($message);
    }

    public function hasBlockingFailures(): bool
    {
        return $this->errorCount > 0;
    }

    /**
     * Any issue that should trigger interactive confirmation on real runs.
     */
    public function hasAnyIssues(): bool
    {
        return $this->warningCount > 0 || $this->errorCount > 0;
    }
}
