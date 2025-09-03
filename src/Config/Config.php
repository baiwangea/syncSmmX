<?php

declare(strict_types=1);

namespace SyncSmm\Config;

use Dotenv\Dotenv;

class Config
{
    private static array $config = [];
    private static bool $loaded = false;

    public static function load(string $basePath = null): void
    {
        if (self::$loaded) {
            return;
        }

        $basePath = $basePath ?? dirname(__DIR__, 2);
        
        if (file_exists($basePath . '/.env')) {
            $dotenv = Dotenv::createImmutable($basePath);
            $dotenv->load();
        }

        self::$config = [
            'app' => [
                'name' => self::env('APP_NAME', 'SyncSMM'),
                'env' => self::env('APP_ENV', 'development'),
                'debug' => self::env('APP_DEBUG', false),
            ],
            'database' => [
                'driver' => self::env('DB_DRIVER', 'sqlite'),
                'path' => self::env('DB_PATH', $basePath . '/storage/database/app.db'),
            ],
            'source_api' => [
                'base_url' => self::env('SOURCE_API_URL', ''),
                'key' => self::env('SOURCE_API_KEY', ''),
                'secret' => self::env('SOURCE_API_SECRET', ''),
                'timeout' => (int) self::env('SOURCE_API_TIMEOUT', 30),
            ],
            'smm_api' => [
                'base_url' => self::env('SMM_API_URL', 'https://smm-x.com/api'),
                'key' => self::env('SMM_API_KEY', 'f311620fc24d9b3ab97d82bc898bc32a'),
                'timeout' => (int) self::env('SMM_API_TIMEOUT', 30),
            ],
            'sync' => [
                'order_interval' => (int) self::env('ORDER_SYNC_INTERVAL', 60), // seconds
                'price_sync_interval' => (int) self::env('PRICE_SYNC_INTERVAL', 3600), // seconds
                'status_sync_interval' => (int) self::env('STATUS_SYNC_INTERVAL', 300), // seconds
                'balance_check_time' => self::env('BALANCE_CHECK_TIME', '00:00'), // HH:MM format
            ],
            'logging' => [
                'level' => self::env('LOG_LEVEL', 'info'),
                'path' => self::env('LOG_PATH', $basePath . '/storage/logs'),
                'max_files' => (int) self::env('LOG_MAX_FILES', 14),
            ],
        ];

        self::$loaded = true;
    }

    public static function get(string $key, $default = null)
    {
        if (!self::$loaded) {
            self::load();
        }

        $keys = explode('.', $key);
        $value = self::$config;

        foreach ($keys as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public static function all(): array
    {
        if (!self::$loaded) {
            self::load();
        }

        return self::$config;
    }

    private static function env(string $key, $default = null)
    {
        $value = $_ENV[$key] ?? getenv($key);
        
        if ($value === false) {
            return $default;
        }

        return match (strtolower($value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'empty', '(empty)' => '',
            'null', '(null)' => null,
            default => $value,
        };
    }
}