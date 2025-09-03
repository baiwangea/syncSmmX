<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use SyncSmm\Api\SourcePlatformApi;
use SyncSmm\Api\SmmXApi;
use SyncSmm\Models\SyncLog;
use Psr\Log\LoggerInterface;

class PriceSyncService
{
    private SourcePlatformApi $sourceApi;
    private SmmXApi $smmXApi;
    private SyncLog $syncLog;
    private ProductMappingService $mappingService;
    private LoggerInterface $logger;

    public function __construct(
        SourcePlatformApi $sourceApi,
        SmmXApi $smmXApi,
        SyncLog $syncLog,
        ProductMappingService $mappingService,
        LoggerInterface $logger
    ) {
        $this->sourceApi = $sourceApi;
        $this->smmXApi = $smmXApi;
        $this->syncLog = $syncLog;
        $this->mappingService = $mappingService;
        $this->logger = $logger;
    }

    public function syncPrices(): bool
    {
        $startTime = microtime(true);
        $processed = 0;
        $errors = [];

        try {
            $this->logger->info('Starting price synchronization');

            $smmServices = $this->smmXApi->getServices();
            $activeMappings = $this->mappingService->getAllActiveMappings();

            foreach ($activeMappings as $mapping) {
                try {
                    if ($this->syncServicePrice($mapping, $smmServices)) {
                        $processed++;
                    }
                } catch (\Exception $e) {
                    $errors[] = "Service {$mapping['source_service_id']}: {$e->getMessage()}";
                    $this->logger->error('Failed to sync service price', [
                        'source_service_id' => $mapping['source_service_id'],
                        'smm_service_id' => $mapping['smm_service_id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $executionTime = microtime(true) - $startTime;
            $status = empty($errors) ? 'success' : 'partial';
            $message = empty($errors) ? 
                'All prices synchronized successfully' : 
                'Some price syncs failed: ' . implode('; ', array_slice($errors, 0, 3));

            $this->syncLog->logSync('price_sync', $status, $message, $processed, $executionTime);
            
            $this->logger->info('Price synchronization completed', [
                'processed' => $processed,
                'errors' => count($errors),
                'execution_time' => $executionTime,
            ]);

            return empty($errors);
        } catch (\Exception $e) {
            $executionTime = microtime(true) - $startTime;
            $this->syncLog->logSync('price_sync', 'error', $e->getMessage(), $processed, $executionTime);
            
            $this->logger->error('Price synchronization failed', [
                'error' => $e->getMessage(),
                'processed' => $processed,
                'execution_time' => $executionTime,
            ]);

            return false;
        }
    }

    private function syncServicePrice(array $mapping, array $smmServices): bool
    {
        $smmService = $this->findServiceById($smmServices, $mapping['smm_service_id']);
        
        if (!$smmService) {
            throw new \Exception("SMM service not found: {$mapping['smm_service_id']}");
        }

        $smmPrice = (float) ($smmService['rate'] ?? 0);
        $priceRatio = (float) ($mapping['price_ratio'] ?? 1.0);
        $newSourcePrice = $smmPrice * $priceRatio;

        $response = $this->sourceApi->updateServicePrice(
            $mapping['source_service_id'], 
            $newSourcePrice
        );

        if (isset($response['success']) && $response['success']) {
            $this->logger->info('Price updated successfully', [
                'source_service_id' => $mapping['source_service_id'],
                'smm_service_id' => $mapping['smm_service_id'],
                'old_price' => $smmPrice,
                'new_price' => $newSourcePrice,
                'ratio' => $priceRatio,
            ]);

            return true;
        } else {
            throw new \Exception('Price update failed: ' . ($response['message'] ?? 'Unknown error'));
        }
    }

    private function findServiceById(array $services, string $serviceId): ?array
    {
        foreach ($services as $service) {
            if ((string) $service['service'] === $serviceId || (string) $service['id'] === $serviceId) {
                return $service;
            }
        }

        return null;
    }

    public function getPriceSyncStats(): array
    {
        $recentLogs = $this->syncLog->getRecentLogs('price_sync', 10);
        
        $totalSyncs = count($recentLogs);
        $successfulSyncs = count(array_filter($recentLogs, fn($log) => $log['status'] === 'success'));
        $failedSyncs = $totalSyncs - $successfulSyncs;

        return [
            'total_syncs' => $totalSyncs,
            'successful_syncs' => $successfulSyncs,
            'failed_syncs' => $failedSyncs,
            'success_rate' => $totalSyncs > 0 ? round(($successfulSyncs / $totalSyncs) * 100, 2) : 0,
            'last_sync' => $recentLogs[0] ?? null,
        ];
    }
}