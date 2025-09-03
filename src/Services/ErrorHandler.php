<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use SyncSmm\Config\Config;
use Psr\Log\LoggerInterface;

class ErrorHandler
{
    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public function register(): void
    {
        set_error_handler([$this, 'handleError']);
        set_exception_handler([$this, 'handleException']);
        register_shutdown_function([$this, 'handleShutdown']);
    }

    public function handleError(int $severity, string $message, string $file = '', int $line = 0): bool
    {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        $context = [
            'severity' => $severity,
            'file' => $file,
            'line' => $line,
        ];

        switch ($severity) {
            case E_ERROR:
            case E_USER_ERROR:
            case E_RECOVERABLE_ERROR:
                $this->logger->error($message, $context);
                break;
            case E_WARNING:
            case E_USER_WARNING:
                $this->logger->warning($message, $context);
                break;
            case E_NOTICE:
            case E_USER_NOTICE:
                $this->logger->notice($message, $context);
                break;
            default:
                $this->logger->info($message, $context);
                break;
        }

        return true;
    }

    public function handleException(\Throwable $exception): void
    {
        $this->logger->critical('Uncaught exception', [
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString(),
            'code' => $exception->getCode(),
        ]);

        if (Config::get('app.debug')) {
            echo "Fatal error: {$exception->getMessage()}\n";
            echo "File: {$exception->getFile()}:{$exception->getLine()}\n";
            echo "Trace:\n{$exception->getTraceAsString()}\n";
        }

        exit(1);
    }

    public function handleShutdown(): void
    {
        $error = error_get_last();
        
        if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            $this->logger->critical('Fatal error during shutdown', [
                'message' => $error['message'],
                'file' => $error['file'],
                'line' => $error['line'],
                'type' => $error['type'],
            ]);
        }
    }

    public static function setup(): void
    {
        $logger = LoggerService::getLogger();
        $errorHandler = new self($logger);
        $errorHandler->register();
    }
}