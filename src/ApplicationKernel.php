<?php

declare(strict_types=1);

namespace SyncSmm;

use React\EventLoop\Factory;
use React\EventLoop\LoopInterface;
use Psr\Log\LoggerInterface;

use SyncSmm\Config\Config;
use SyncSmm\Database\DatabaseManager;
use SyncSmm\Scheduler\TaskScheduler;

use SyncSmm\Api\SourcePlatformApi;
use SyncSmm\Api\SmmXApi;

use SyncSmm\Models\BalanceLog;
use SyncSmm\Models\Order;
use SyncSmm\Models\ProductMapping;
use SyncSmm\Models\SyncLog;

use SyncSmm\Services\BalanceCheckService;
use SyncSmm\Services\ErrorHandler;
use SyncSmm\Services\LoggerService;
use SyncSmm\Services\OrderProcessingService;
use SyncSmm\Services\OrderStatusSyncService;
use SyncSmm\Services\OrderSyncService;
use SyncSmm\Services\PriceSyncService;
use SyncSmm\Services\ProductMappingService;

class ApplicationKernel
{
    private LoopInterface $loop;
    private LoggerInterface $logger;
    private TaskScheduler $scheduler;
    private array $services = [];
    private static ?self $instance = null;
    private float $startTime;

    public function __construct()
    {
        $this->startTime = microtime(true);
        self::$instance = $this;
        
        Config::load();
        $this->logger = LoggerService::create();
        ErrorHandler::setup();
        
        $this->loop = Factory::create();
        $this->scheduler = new TaskScheduler($this->loop, $this->logger);
        
        $this->initializeServices();
        $this->setupTasks();
    }

    public static function getInstance(): ?self
    {
        return self::$instance;
    }

    private function initializeServices(): void
    {
        $sourceApi = new SourcePlatformApi();
        $smmXApi = new SmmXApi();
        
        $orderModel = new Order();
        $productMappingModel = new ProductMapping();
        $balanceLogModel = new BalanceLog();
        $syncLogModel = new SyncLog();
        
        $this->services = [
            'mapping' => new ProductMappingService(
                $productMappingModel,
                $sourceApi,
                $smmXApi,
                $this->logger
            ),
            'order_sync' => new OrderSyncService(
                $sourceApi,
                $smmXApi,
                $orderModel,
                $syncLogModel,
                new ProductMappingService($productMappingModel, $sourceApi, $smmXApi, $this->logger),
                $this->logger
            ),
            'order_processing' => new OrderProcessingService(
                $smmXApi,
                $orderModel,
                $syncLogModel,
                new ProductMappingService($productMappingModel, $sourceApi, $smmXApi, $this->logger),
                $this->logger
            ),
            'balance_check' => new BalanceCheckService(
                $sourceApi,
                $smmXApi,
                $balanceLogModel,
                $syncLogModel,
                $this->logger
            ),
            'price_sync' => new PriceSyncService(
                $sourceApi,
                $smmXApi,
                $syncLogModel,
                new ProductMappingService($productMappingModel, $sourceApi, $smmXApi, $this->logger),
                $this->logger
            ),
            'status_sync' => new OrderStatusSyncService(
                $sourceApi,
                $smmXApi,
                $orderModel,
                $syncLogModel,
                $this->logger
            ),
        ];

        $this->logger->info('Services initialized successfully');
    }

    private function setupTasks(): void
    {
        $orderSyncInterval = Config::get('sync.order_interval', 60);
        $priceSyncInterval = Config::get('sync.price_sync_interval', 3600);
        $statusSyncInterval = Config::get('sync.status_sync_interval', 300);
        $balanceCheckTime = Config::get('sync.balance_check_time', '00:00');

        $this->scheduler->addPeriodicTask('order_sync', function() {
            return $this->services['order_sync']->syncOrders();
        }, $orderSyncInterval);

        $this->scheduler->addPeriodicTask('order_processing', function() {
            return $this->services['order_processing']->processNewOrders();
        }, 30);

        $this->scheduler->addPeriodicTask('price_sync', function() {
            return $this->services['price_sync']->syncPrices();
        }, $priceSyncInterval);

        $this->scheduler->addPeriodicTask('status_sync', function() {
            return $this->services['status_sync']->syncOrderStatus();
        }, $statusSyncInterval);

        $this->scheduler->addDailyTask('balance_check', function() {
            return $this->services['balance_check']->checkAllBalances();
        }, $balanceCheckTime);

        $this->scheduler->addPeriodicTask('service_mapping', function() {
            return $this->services['mapping']->syncServices();
        }, 3600);

        $this->scheduler->addPeriodicTask('retry_failed_orders', function() {
            return $this->services['order_processing']->retryFailedOrders();
        }, 600);

        $this->logger->info('Tasks scheduled successfully');
    }

    public function getLoop(): LoopInterface
    {
        return $this->loop;
    }

    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }

    public function getScheduler(): TaskScheduler
    {
        return $this->scheduler;
    }

    public function getServices(): array
    {
        return $this->services;
    }

    public function getService(string $name)
    {
        return $this->services[$name] ?? null;
    }

    public function getUptime(): string
    {
        $uptime = microtime(true) - $this->startTime;
        return gmdate('H:i:s', (int)$uptime);
    }

    public function run(): void
    {
        $this->logger->info('Starting SyncSMM Application', [
            'version' => '1.0.0',
            'environment' => Config::get('app.env'),
            'debug' => Config::get('app.debug'),
        ]);

        pcntl_async_signals(true);
        
        pcntl_signal(SIGTERM, function() {
            $this->shutdown();
        });
        
        pcntl_signal(SIGINT, function() {
            $this->shutdown();
        });

        $this->scheduler->start();
        $this->loop->run();
    }

    public function shutdown(): void
    {
        $this->logger->info('Shutting down SyncSMM Application');
        
        $this->scheduler->stop();
        DatabaseManager::closeConnection();
        
        $this->logger->info('Application shutdown completed');
        
        $this->loop->stop();
        exit(0);
    }

    public function runTask(string $taskName): bool
    {
        if (!isset($this->services[$taskName])) {
            $this->logger->error("Unknown task: {$taskName}");
            return false;
        }

        $this->logger->info("Running task manually: {$taskName}");

        try {
            switch ($taskName) {
                case 'order_sync':
                    return $this->services['order_sync']->syncOrders();
                case 'order_processing':
                    return $this->services['order_processing']->processNewOrders();
                case 'price_sync':
                    return $this->services['price_sync']->syncPrices();
                case 'status_sync':
                    return $this->services['status_sync']->syncOrderStatus();
                case 'balance_check':
                    return $this->services['balance_check']->checkAllBalances();
                case 'service_mapping':
                    return $this->services['mapping']->syncServices();
                default:
                    return false;
            }
        } catch (\Exception $e) {
            $this->logger->error("Task execution failed: {$taskName}", [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}