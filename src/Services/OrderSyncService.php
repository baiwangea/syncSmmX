<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use SyncSmm\Api\SourcePlatformApi;
use SyncSmm\Api\SmmXApi;
use SyncSmm\Models\Order;
use SyncSmm\Models\SyncLog;
use Psr\Log\LoggerInterface;

class OrderSyncService
{
    private SourcePlatformApi $sourceApi;
    private SmmXApi $smmXApi;
    private Order $orderModel;
    private SyncLog $syncLog;
    private ProductMappingService $mappingService;
    private LoggerInterface $logger;

    public function __construct(
        SourcePlatformApi $sourceApi,
        SmmXApi $smmXApi,
        Order $orderModel,
        SyncLog $syncLog,
        ProductMappingService $mappingService,
        LoggerInterface $logger
    ) {
        $this->sourceApi = $sourceApi;
        $this->smmXApi = $smmXApi;
        $this->orderModel = $orderModel;
        $this->syncLog = $syncLog;
        $this->mappingService = $mappingService;
        $this->logger = $logger;
    }

    public function syncOrders(): bool
    {
        $startTime = microtime(true);
        $processed = 0;
        $errors = [];

        try {
            $this->logger->info('Starting order synchronization');

            $sourceOrders = $this->sourceApi->getOrders();
            
            foreach ($sourceOrders as $sourceOrder) {
                try {
                    if ($this->processOrder($sourceOrder)) {
                        $processed++;
                    }
                } catch (\Exception $e) {
                    $errors[] = "Order {$sourceOrder['id']}: {$e->getMessage()}";
                    $this->logger->error('Failed to process order', [
                        'order_id' => $sourceOrder['id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $executionTime = microtime(true) - $startTime;
            $status = empty($errors) ? 'success' : 'partial';
            $message = empty($errors) ? 
                'All orders processed successfully' : 
                'Some orders failed: ' . implode('; ', array_slice($errors, 0, 3));

            $this->syncLog->logSync('order_sync', $status, $message, $processed, $executionTime);
            
            $this->logger->info('Order synchronization completed', [
                'processed' => $processed,
                'errors' => count($errors),
                'execution_time' => $executionTime,
            ]);

            return empty($errors);
        } catch (\Exception $e) {
            $executionTime = microtime(true) - $startTime;
            $this->syncLog->logSync('order_sync', 'error', $e->getMessage(), $processed, $executionTime);
            
            $this->logger->error('Order synchronization failed', [
                'error' => $e->getMessage(),
                'processed' => $processed,
                'execution_time' => $executionTime,
            ]);

            return false;
        }
    }

    private function processOrder(array $sourceOrder): bool
    {
        $existingOrder = $this->orderModel->findBySourceOrderId($sourceOrder['id']);
        
        if ($existingOrder) {
            return $this->updateExistingOrder($existingOrder, $sourceOrder);
        } else {
            return $this->createNewOrder($sourceOrder);
        }
    }

    private function createNewOrder(array $sourceOrder): bool
    {
        $orderData = [
            'order_id' => $this->generateOrderId(),
            'source_order_id' => $sourceOrder['id'],
            'service_id' => $sourceOrder['service'],
            'link' => $sourceOrder['link'],
            'quantity' => $sourceOrder['quantity'],
            'charge' => $sourceOrder['charge'] ?? 0,
            'start_count' => $sourceOrder['start_count'] ?? 0,
            'remains' => $sourceOrder['remains'] ?? $sourceOrder['quantity'],
            'status' => $this->mapStatus($sourceOrder['status'] ?? 'pending'),
            'source_status' => $sourceOrder['status'] ?? 'pending',
        ];

        $orderId = $this->orderModel->create($orderData);
        
        $this->logger->info('New order created', [
            'order_id' => $orderData['order_id'],
            'source_order_id' => $sourceOrder['id'],
        ]);

        return $orderId > 0;
    }

    private function updateExistingOrder(array $existingOrder, array $sourceOrder): bool
    {
        $updateData = [];
        $hasChanges = false;

        $fieldsToCheck = [
            'charge' => $sourceOrder['charge'] ?? $existingOrder['charge'],
            'start_count' => $sourceOrder['start_count'] ?? $existingOrder['start_count'],
            'remains' => $sourceOrder['remains'] ?? $existingOrder['remains'],
            'source_status' => $sourceOrder['status'] ?? $existingOrder['source_status'],
        ];

        foreach ($fieldsToCheck as $field => $newValue) {
            if ($existingOrder[$field] != $newValue) {
                $updateData[$field] = $newValue;
                $hasChanges = true;
            }
        }

        $newStatus = $this->mapStatus($sourceOrder['status'] ?? 'pending');
        if ($existingOrder['status'] !== $newStatus) {
            $updateData['status'] = $newStatus;
            $hasChanges = true;
        }

        if ($hasChanges) {
            $result = $this->orderModel->update($existingOrder['id'], $updateData);
            
            $this->logger->info('Order updated', [
                'order_id' => $existingOrder['order_id'],
                'changes' => $updateData,
            ]);

            return $result;
        }

        return true;
    }

    private function mapStatus(string $sourceStatus): string
    {
        $statusMap = [
            'pending' => 'pending',
            'in_progress' => 'processing',
            'processing' => 'processing',
            'completed' => 'completed',
            'partial' => 'partial',
            'cancelled' => 'cancelled',
            'refunded' => 'refunded',
        ];

        return $statusMap[strtolower($sourceStatus)] ?? 'pending';
    }

    private function generateOrderId(): string
    {
        return 'ORD-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
    }

    public function getOrderStats(): array
    {
        return [
            'total' => $this->orderModel->count(),
            'pending' => $this->orderModel->count(['status' => 'pending']),
            'processing' => $this->orderModel->count(['status' => 'processing']),
            'completed' => $this->orderModel->count(['status' => 'completed']),
            'cancelled' => $this->orderModel->count(['status' => 'cancelled']),
        ];
    }

    public function getRecentSyncLogs(int $limit = 10): array
    {
        return $this->syncLog->getRecentLogs('order_sync', $limit);
    }
}