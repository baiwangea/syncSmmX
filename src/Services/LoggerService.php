<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Formatter\LineFormatter;
use Monolog\Processor\PsrLogMessageProcessor;
use SyncSmm\Config\Config;

class LoggerService
{
    private static ?Logger $logger = null;

    public static function create(): Logger
    {
        if (self::$logger !== null) {
            return self::$logger;
        }

        $config = Config::get('logging');
        
        $logger = new Logger('SyncSMM');
        
        $logPath = $config['path'];
        if (!is_dir($logPath)) {
            mkdir($logPath, 0755, true);
        }

        $formatter = new LineFormatter(
            "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n",
            'Y-m-d H:i:s'
        );

        $fileHandler = new RotatingFileHandler(
            $logPath . '/app.log',
            $config['max_files'],
            self::getLogLevel($config['level'])
        );
        $fileHandler->setFormatter($formatter);
        
        $errorHandler = new RotatingFileHandler(
            $logPath . '/error.log',
            $config['max_files'],
            Logger::ERROR
        );
        $errorHandler->setFormatter($formatter);

        $logger->pushHandler($fileHandler);
        $logger->pushHandler($errorHandler);
        $logger->pushProcessor(new PsrLogMessageProcessor());

        $consoleHandler = new StreamHandler('php://stdout', self::getLogLevel($config['level']));
        $consoleHandler->setFormatter($formatter);
        $logger->pushHandler($consoleHandler);

        self::$logger = $logger;
        
        return $logger;
    }

    private static function getLogLevel(string $level): int
    {
        return match (strtolower($level)) {
            'emergency' => Logger::EMERGENCY,
            'alert' => Logger::ALERT,
            'critical' => Logger::CRITICAL,
            'error' => Logger::ERROR,
            'warning' => Logger::WARNING,
            'notice' => Logger::NOTICE,
            'info' => Logger::INFO,
            'debug' => Logger::DEBUG,
            default => Logger::INFO,
        };
    }

    public static function getLogger(): Logger
    {
        return self::$logger ?? self::create();
    }
}