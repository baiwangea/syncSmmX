<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use SyncSmm\Api\SourcePlatformApi;
use SyncSmm\Api\SmmXApi;
use SyncSmm\Models\Order;
use SyncSmm\Models\SyncLog;
use Psr\Log\LoggerInterface;

class OrderStatusSyncService
{
    private SourcePlatformApi $sourceApi;
    private SmmXApi $smmXApi;
    private Order $orderModel;
    private SyncLog $syncLog;
    private LoggerInterface $logger;

    public function __construct(
        SourcePlatformApi $sourceApi,
        SmmXApi $smmXApi,
        Order $orderModel,
        SyncLog $syncLog,
        LoggerInterface $logger
    ) {
        $this->sourceApi = $sourceApi;
        $this->smmXApi = $smmXApi;
        $this->orderModel = $orderModel;
        $this->syncLog = $syncLog;
        $this->logger = $logger;
    }

    public function syncOrderStatus(): bool
    {
        $startTime = microtime(true);
        $processed = 0;
        $errors = [];

        try {
            $this->logger->info('Starting order status synchronization');

            $ordersToUpdate = $this->orderModel->findOrdersNeedingStatusUpdate();

            if (empty($ordersToUpdate)) {
                $this->logger->info('No orders need status update');
                return true;
            }

            $smmOrderIds = array_filter(array_column($ordersToUpdate, 'smm_order_id'));
            
            if (!empty($smmOrderIds)) {
                $smmStatusData = $this->getSmmOrderStatuses($smmOrderIds);
            } else {
                $smmStatusData = [];
            }

            foreach ($ordersToUpdate as $order) {
                try {
                    if ($this->updateOrderStatus($order, $smmStatusData)) {
                        $processed++;
                    }
                } catch (\Exception $e) {
                    $errors[] = "Order {$order['order_id']}: {$e->getMessage()}";
                    $this->logger->error('Failed to update order status', [
                        'order_id' => $order['order_id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $executionTime = microtime(true) - $startTime;
            $status = empty($errors) ? 'success' : 'partial';
            $message = empty($errors) ? 
                'All order statuses synchronized successfully' : 
                'Some order status syncs failed: ' . implode('; ', array_slice($errors, 0, 3));

            $this->syncLog->logSync('status_sync', $status, $message, $processed, $executionTime);
            
            $this->logger->info('Order status synchronization completed', [
                'processed' => $processed,
                'errors' => count($errors),
                'execution_time' => $executionTime,
            ]);

            return empty($errors);
        } catch (\Exception $e) {
            $executionTime = microtime(true) - $startTime;
            $this->syncLog->logSync('status_sync', 'error', $e->getMessage(), $processed, $executionTime);
            
            $this->logger->error('Order status synchronization failed', [
                'error' => $e->getMessage(),
                'processed' => $processed,
                'execution_time' => $executionTime,
            ]);

            return false;
        }
    }

    private function getSmmOrderStatuses(array $smmOrderIds): array
    {
        try {
            $batchSize = 100;
            $statusData = [];

            for ($i = 0; $i < count($smmOrderIds); $i += $batchSize) {
                $batch = array_slice($smmOrderIds, $i, $batchSize);
                $batchResponse = $this->smmXApi->getMultipleOrderStatus($batch);
                
                if (is_array($batchResponse)) {
                    $statusData = array_merge($statusData, $batchResponse);
                }
            }

            return $statusData;
        } catch (\Exception $e) {
            $this->logger->warning('Failed to get SMM order statuses', [
                'error' => $e->getMessage(),
                'order_count' => count($smmOrderIds),
            ]);

            return [];
        }
    }

    private function updateOrderStatus(array $order, array $smmStatusData): bool
    {
        $updated = false;
        $updateData = [];

        if ($order['smm_order_id'] && isset($smmStatusData[$order['smm_order_id']])) {
            $smmStatus = $smmStatusData[$order['smm_order_id']];
            
            $newSmmStatus = $smmStatus['status'] ?? $order['smm_status'];
            $newCharge = isset($smmStatus['charge']) ? (float) $smmStatus['charge'] : $order['charge'];
            $newStartCount = isset($smmStatus['start_count']) ? (int) $smmStatus['start_count'] : $order['start_count'];
            $newRemains = isset($smmStatus['remains']) ? (int) $smmStatus['remains'] : $order['remains'];

            if ($order['smm_status'] !== $newSmmStatus) {
                $updateData['smm_status'] = $newSmmStatus;
                $updateData['status'] = $this->mapSmmStatusToLocal($newSmmStatus);
                $updated = true;
            }

            if ($order['charge'] != $newCharge && $newCharge > 0) {
                $updateData['charge'] = $newCharge;
                $updated = true;
            }

            if ($order['start_count'] !== $newStartCount && $newStartCount > 0) {
                $updateData['start_count'] = $newStartCount;
                $updated = true;
            }

            if ($order['remains'] !== $newRemains) {
                $updateData['remains'] = $newRemains;
                $updated = true;
            }

            if ($updated) {
                $this->orderModel->update($order['id'], $updateData);
                
                $this->logger->info('Order status updated from SMM data', [
                    'order_id' => $order['order_id'],
                    'smm_order_id' => $order['smm_order_id'],
                    'old_status' => $order['smm_status'],
                    'new_status' => $newSmmStatus,
                    'changes' => $updateData,
                ]);

                $this->syncStatusToSource($order, $updateData);
            }
        }

        return $updated;
    }

    private function syncStatusToSource(array $order, array $updatedData): void
    {
        if (!$order['source_order_id'] || !isset($updatedData['status'])) {
            return;
        }

        try {
            $sourceStatus = $this->mapLocalStatusToSource($updatedData['status']);
            
            $response = $this->sourceApi->updateOrderStatus($order['source_order_id'], $sourceStatus);
            
            if (isset($response['success']) && $response['success']) {
                $this->orderModel->updateSourceStatus($order['id'], $sourceStatus);
                
                $this->logger->info('Order status synced to source', [
                    'order_id' => $order['order_id'],
                    'source_order_id' => $order['source_order_id'],
                    'status' => $sourceStatus,
                ]);
            }
        } catch (\Exception $e) {
            $this->logger->warning('Failed to sync status to source platform', [
                'order_id' => $order['order_id'],
                'source_order_id' => $order['source_order_id'],
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function mapSmmStatusToLocal(string $smmStatus): string
    {
        $statusMap = [
            'Pending' => 'pending',
            'In progress' => 'processing',
            'Processing' => 'processing',
            'Completed' => 'completed',
            'Partial' => 'partial',
            'Canceled' => 'cancelled',
            'Cancelled' => 'cancelled',
            'Refunded' => 'refunded',
        ];

        return $statusMap[$smmStatus] ?? strtolower($smmStatus);
    }

    private function mapLocalStatusToSource(string $localStatus): string
    {
        $statusMap = [
            'pending' => 'pending',
            'processing' => 'in_progress',
            'completed' => 'completed',
            'partial' => 'partial',
            'cancelled' => 'cancelled',
            'refunded' => 'refunded',
        ];

        return $statusMap[$localStatus] ?? $localStatus;
    }

    public function getStatusSyncStats(): array
    {
        $recentLogs = $this->syncLog->getRecentLogs('status_sync', 10);
        
        $totalSyncs = count($recentLogs);
        $successfulSyncs = count(array_filter($recentLogs, fn($log) => $log['status'] === 'success'));
        $failedSyncs = $totalSyncs - $successfulSyncs;

        return [
            'total_syncs' => $totalSyncs,
            'successful_syncs' => $successfulSyncs,
            'failed_syncs' => $failedSyncs,
            'success_rate' => $totalSyncs > 0 ? round(($successfulSyncs / $totalSyncs) * 100, 2) : 0,
            'last_sync' => $recentLogs[0] ?? null,
            'orders_needing_update' => $this->orderModel->count([
                'smm_order_id' => ['!=' => null],
                'status' => ['NOT IN' => ['completed', 'cancelled', 'refunded']]
            ]),
        ];
    }
}