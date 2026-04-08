<?php

declare(strict_types=1);

namespace Stan\Test\Support\Logging;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger as MonologLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use RuntimeException;
use Stringable;

/**
 * Processing run logger: debug+ to {@see ERROR_LOG_FILENAME} under the project `var/logs` directory, warning+ to stderr.
 *
 * Single shared instance so stream handlers are not duplicated across the pipeline.
 */
final class ProcessingLogger implements LoggerInterface
{
    use LoggerTrait;

    public const string ERROR_LOG_FILENAME = 'processing-errors.log';

    private static ?self $instance = null;

    private readonly MonologLogger $logger;

    private readonly string $errorLogFilePath;

    private function __construct()
    {
        $projectRoot = dirname(__DIR__, 3);
        $logDirectory = $projectRoot.DIRECTORY_SEPARATOR.'var'.DIRECTORY_SEPARATOR.'logs';
        if (!is_dir($logDirectory)) {
            if (!mkdir($logDirectory, 0775, true) && !is_dir($logDirectory)) {
                throw new RuntimeException('Cannot create log directory: '.$logDirectory);
            }
        }

        $this->errorLogFilePath = $logDirectory.DIRECTORY_SEPARATOR.self::ERROR_LOG_FILENAME;

        $this->logger = new MonologLogger('process');

        $fileHandler = new StreamHandler($this->errorLogFilePath, Level::Debug, true, null, false);
        $fileHandler->setFormatter(new LineFormatter(
            "[%datetime%] %level_name%: %message% %context% %extra%\n",
            'Y-m-d H:i:s',
            true,
            true
        ));
        $this->logger->pushHandler($fileHandler);

        //$stderr = new StreamHandler('php://stderr', Level::Warning, false);
        //$stderr->setFormatter(new LineFormatter("%level_name%: %message% %context%\n"));
        //$this->logger->pushHandler($stderr);
    }

    /**
     * @return self
     */
    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * @return string
     */
    public function errorLogFilePath(): string
    {
        return $this->errorLogFilePath;
    }

    /**
     * @param $level
     * @param  string|Stringable  $message
     * @param  array  $context
     * @return void
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->logger->log($level, $message, $context);
    }
}
