<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use SyncSmm\Api\SmmXApi;
use SyncSmm\Models\Order;
use SyncSmm\Models\SyncLog;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;

class OrderProcessingService
{
    private SmmXApi $smmXApi;
    private Order $orderModel;
    private SyncLog $syncLog;
    private ProductMappingService $mappingService;
    private LoggerInterface $logger;

    public function __construct(
        SmmXApi $smmXApi,
        Order $orderModel,
        SyncLog $syncLog,
        ProductMappingService $mappingService,
        LoggerInterface $logger
    ) {
        $this->smmXApi = $smmXApi;
        $this->orderModel = $orderModel;
        $this->syncLog = $syncLog;
        $this->mappingService = $mappingService;
        $this->logger = $logger;
    }

    public function processNewOrders(): bool
    {
        $startTime = microtime(true);
        $processed = 0;
        $errors = [];

        try {
            $this->logger->info('Starting new order processing');

            $pendingOrders = $this->orderModel->findPendingOrders();
            
            foreach ($pendingOrders as $order) {
                try {
                    if ($this->processOrder($order)) {
                        $processed++;
                    }
                } catch (\Exception $e) {
                    $errors[] = "Order {$order['order_id']}: {$e->getMessage()}";
                    $this->logger->error('Failed to process order', [
                        'order_id' => $order['order_id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $executionTime = microtime(true) - $startTime;
            $status = empty($errors) ? 'success' : 'partial';
            $message = empty($errors) ? 
                'All orders processed successfully' : 
                'Some orders failed: ' . implode('; ', array_slice($errors, 0, 3));

            $this->syncLog->logSync('order_processing', $status, $message, $processed, $executionTime);
            
            $this->logger->info('New order processing completed', [
                'processed' => $processed,
                'errors' => count($errors),
                'execution_time' => $executionTime,
            ]);

            return empty($errors);
        } catch (\Exception $e) {
            $executionTime = microtime(true) - $startTime;
            $this->syncLog->logSync('order_processing', 'error', $e->getMessage(), $processed, $executionTime);
            
            $this->logger->error('New order processing failed', [
                'error' => $e->getMessage(),
                'processed' => $processed,
                'execution_time' => $executionTime,
            ]);

            return false;
        }
    }

    private function processOrder(array $order): bool
    {
        $this->logger->info('Processing order', [
            'order_id' => $order['order_id'],
            'service_id' => $order['service_id'],
        ]);

        $mappedServiceId = $this->mappingService->getMappedSmmServiceId($order['service_id']);
        
        if (!$mappedServiceId) {
            throw new \Exception("No service mapping found for service ID: {$order['service_id']}");
        }

        $smmOrderData = [
            'service' => $mappedServiceId,
            'link' => $order['link'],
            'quantity' => $order['quantity'],
        ];

        if (!empty($order['custom_comments'])) {
            $smmOrderData['custom_comments'] = $order['custom_comments'];
        }

        if (!empty($order['custom_link'])) {
            $smmOrderData['custom_link'] = $order['custom_link'];
        }

        $response = $this->smmXApi->addOrder(
            $mappedServiceId,
            $order['link'],
            $order['quantity'],
            $smmOrderData
        );

        if (!isset($response['order'])) {
            throw new \Exception('Invalid response from SMM-X API');
        }

        $updateData = [
            'smm_order_id' => $response['order'],
            'status' => 'processing',
            'smm_status' => 'processing',
        ];

        if (isset($response['charge'])) {
            $updateData['charge'] = $response['charge'];
        }

        $result = $this->orderModel->update($order['id'], $updateData);

        if ($result) {
            $this->logger->info('Order successfully submitted to SMM-X', [
                'order_id' => $order['order_id'],
                'smm_order_id' => $response['order'],
                'charge' => $response['charge'] ?? 'N/A',
            ]);
        }

        return $result;
    }

    public function retryFailedOrders(): bool
    {
        $startTime = microtime(true);
        $processed = 0;
        $errors = [];

        try {
            $this->logger->info('Starting failed order retry');

            $failedOrders = $this->orderModel->findBy(
                ['status' => 'error', 'smm_order_id' => null],
                ['updated_at' => 'ASC'],
                50
            );
            
            foreach ($failedOrders as $order) {
                try {
                    $this->orderModel->update($order['id'], ['status' => 'pending']);
                    
                    if ($this->processOrder($order)) {
                        $processed++;
                    }
                } catch (\Exception $e) {
                    $errors[] = "Order {$order['order_id']}: {$e->getMessage()}";
                    $this->orderModel->update($order['id'], ['status' => 'error']);
                    
                    $this->logger->error('Failed to retry order', [
                        'order_id' => $order['order_id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $executionTime = microtime(true) - $startTime;
            $status = empty($errors) ? 'success' : 'partial';
            $message = empty($errors) ? 
                'All retry orders processed successfully' : 
                'Some retry orders failed: ' . implode('; ', array_slice($errors, 0, 3));

            $this->syncLog->logSync('order_retry', $status, $message, $processed, $executionTime);
            
            $this->logger->info('Failed order retry completed', [
                'processed' => $processed,
                'errors' => count($errors),
                'execution_time' => $executionTime,
            ]);

            return empty($errors);
        } catch (\Exception $e) {
            $executionTime = microtime(true) - $startTime;
            $this->syncLog->logSync('order_retry', 'error', $e->getMessage(), $processed, $executionTime);
            
            $this->logger->error('Failed order retry process failed', [
                'error' => $e->getMessage(),
                'processed' => $processed,
                'execution_time' => $executionTime,
            ]);

            return false;
        }
    }

    public function cancelOrder(string $orderId, string $reason = ''): bool
    {
        try {
            $order = $this->orderModel->findByOrderId($orderId);
            
            if (!$order) {
                throw new \Exception("Order not found: {$orderId}");
            }

            if ($order['smm_order_id']) {
                try {
                    $this->smmXApi->cancelOrder($order['smm_order_id']);
                } catch (\Exception $e) {
                    $this->logger->warning('Failed to cancel order in SMM-X', [
                        'order_id' => $orderId,
                        'smm_order_id' => $order['smm_order_id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $updateData = [
                'status' => 'cancelled',
                'smm_status' => 'cancelled',
            ];

            if ($reason) {
                $updateData['cancel_reason'] = $reason;
            }

            $result = $this->orderModel->update($order['id'], $updateData);

            if ($result) {
                $this->logger->info('Order cancelled', [
                    'order_id' => $orderId,
                    'reason' => $reason,
                ]);
            }

            return $result;
        } catch (\Exception $e) {
            $this->logger->error('Failed to cancel order', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function refillOrder(string $orderId): bool
    {
        try {
            $order = $this->orderModel->findByOrderId($orderId);
            
            if (!$order) {
                throw new \Exception("Order not found: {$orderId}");
            }

            if (!$order['smm_order_id']) {
                throw new \Exception("Order has no SMM-X order ID");
            }

            $response = $this->smmXApi->createRefill($order['smm_order_id']);

            if (isset($response['refill'])) {
                $this->orderModel->update($order['id'], [
                    'refill_id' => $response['refill'],
                    'status' => 'refilling',
                ]);

                $this->logger->info('Refill created for order', [
                    'order_id' => $orderId,
                    'refill_id' => $response['refill'],
                ]);

                return true;
            }

            return false;
        } catch (\Exception $e) {
            $this->logger->error('Failed to refill order', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}