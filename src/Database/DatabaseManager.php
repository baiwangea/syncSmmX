<?php

declare(strict_types=1);

namespace SyncSmm\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use SyncSmm\Config\Config;

class DatabaseManager
{
    private static ?Connection $connection = null;

    public static function getConnection(): Connection
    {
        if (self::$connection === null) {
            self::$connection = self::createConnection();
            self::initializeTables();
        }

        return self::$connection;
    }

    private static function createConnection(): Connection
    {
        $config = Config::get('database');
        
        $connectionParams = [
            'driver' => 'pdo_sqlite',
            'path' => $config['path'],
        ];

        $dir = dirname($config['path']);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return DriverManager::getConnection($connectionParams);
    }

    private static function initializeTables(): void
    {
        $connection = self::$connection;

        // Orders table
        $connection->executeStatement("
            CREATE TABLE IF NOT EXISTS orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id VARCHAR(255) UNIQUE NOT NULL,
                source_order_id VARCHAR(255),
                smm_order_id VARCHAR(255),
                service_id VARCHAR(255) NOT NULL,
                link VARCHAR(500) NOT NULL,
                quantity INTEGER NOT NULL,
                charge DECIMAL(10,4),
                start_count INTEGER DEFAULT 0,
                remains INTEGER DEFAULT 0,
                status VARCHAR(50) DEFAULT 'pending',
                source_status VARCHAR(50),
                smm_status VARCHAR(50),
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Product mappings table
        $connection->executeStatement("
            CREATE TABLE IF NOT EXISTS product_mappings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                source_service_id VARCHAR(255) NOT NULL,
                smm_service_id VARCHAR(255) NOT NULL,
                source_service_name VARCHAR(500),
                smm_service_name VARCHAR(500),
                price_ratio DECIMAL(10,4) DEFAULT 1.0000,
                is_active BOOLEAN DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(source_service_id, smm_service_id)
            )
        ");

        // Balance logs table
        $connection->executeStatement("
            CREATE TABLE IF NOT EXISTS balance_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                platform VARCHAR(50) NOT NULL,
                balance DECIMAL(15,4) NOT NULL,
                currency VARCHAR(10) DEFAULT 'USD',
                check_date DATE NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Sync logs table
        $connection->executeStatement("
            CREATE TABLE IF NOT EXISTS sync_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sync_type VARCHAR(50) NOT NULL,
                status VARCHAR(20) NOT NULL,
                message TEXT,
                records_processed INTEGER DEFAULT 0,
                execution_time DECIMAL(8,3),
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Run migrations
        self::runMigrations();

        // Create indexes
        $connection->executeStatement("CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status)");
        $connection->executeStatement("CREATE INDEX IF NOT EXISTS idx_orders_created_at ON orders(created_at)");
        $connection->executeStatement("CREATE INDEX IF NOT EXISTS idx_product_mappings_active ON product_mappings(is_active)");
        $connection->executeStatement("CREATE INDEX IF NOT EXISTS idx_balance_logs_date ON balance_logs(check_date)");
        $connection->executeStatement("CREATE INDEX IF NOT EXISTS idx_sync_logs_type ON sync_logs(sync_type)");
    }

    private static function runMigrations(): void
    {
        $connection = self::$connection;

        // Check if sync_logs table has updated_at column
        try {
            $connection->executeQuery("SELECT updated_at FROM sync_logs LIMIT 1");
        } catch (\Exception $e) {
            // Column doesn't exist, add it
            try {
                $connection->executeStatement("ALTER TABLE sync_logs ADD COLUMN updated_at DATETIME DEFAULT CURRENT_TIMESTAMP");
            } catch (\Exception $e) {
                // Column might already exist or other error, ignore
            }
        }
    }

    public static function closeConnection(): void
    {
        if (self::$connection) {
            self::$connection->close();
            self::$connection = null;
        }
    }
}