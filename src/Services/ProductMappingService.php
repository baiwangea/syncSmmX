<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use SyncSmm\Api\SourcePlatformApi;
use SyncSmm\Api\SmmXApi;
use SyncSmm\Models\ProductMapping;
use Psr\Log\LoggerInterface;

class ProductMappingService
{
    private ProductMapping $productMapping;
    private SourcePlatformApi $sourceApi;
    private SmmXApi $smmXApi;
    private LoggerInterface $logger;

    public function __construct(
        ProductMapping $productMapping,
        SourcePlatformApi $sourceApi,
        SmmXApi $smmXApi,
        LoggerInterface $logger
    ) {
        $this->productMapping = $productMapping;
        $this->sourceApi = $sourceApi;
        $this->smmXApi = $smmXApi;
        $this->logger = $logger;
    }

    public function syncServices(): bool
    {
        try {
            $this->logger->info('Starting service synchronization');

            $sourceServices = $this->sourceApi->getServices();
            $smmServices = $this->smmXApi->getServices();

            $this->logger->info('Retrieved services', [
                'source_count' => count($sourceServices),
                'smm_count' => count($smmServices),
            ]);

            $mapped = 0;
            $updated = 0;

            foreach ($sourceServices as $sourceService) {
                $mapping = $this->findBestMatch($sourceService, $smmServices);
                
                if ($mapping) {
                    $existing = $this->productMapping->findActiveMapping(
                        $sourceService['id'],
                        $mapping['service']
                    );

                    $mappingData = [
                        'source_service_id' => $sourceService['id'],
                        'smm_service_id' => $mapping['service'],
                        'source_service_name' => $sourceService['name'] ?? '',
                        'smm_service_name' => $mapping['name'] ?? '',
                        'price_ratio' => $this->calculatePriceRatio(
                            $sourceService['rate'] ?? 0,
                            $mapping['rate'] ?? 0
                        ),
                        'is_active' => 1,
                    ];

                    if ($existing) {
                        $this->productMapping->update($existing['id'], $mappingData);
                        $updated++;
                    } else {
                        $this->productMapping->create($mappingData);
                        $mapped++;
                    }
                }
            }

            $this->logger->info('Service synchronization completed', [
                'mapped' => $mapped,
                'updated' => $updated,
            ]);

            return true;
        } catch (\Exception $e) {
            $this->logger->error('Service synchronization failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    public function getMappedSmmServiceId(string $sourceServiceId): ?string
    {
        $mapping = $this->productMapping->findBySourceServiceId($sourceServiceId);
        
        if (!$mapping) {
            $this->logger->warning('No mapping found for source service', [
                'source_service_id' => $sourceServiceId,
            ]);
            
            return null;
        }

        return $mapping['smm_service_id'];
    }

    public function getMappedSourceServiceId(string $smmServiceId): ?string
    {
        $mapping = $this->productMapping->findBySmmServiceId($smmServiceId);
        
        if (!$mapping) {
            $this->logger->warning('No mapping found for SMM service', [
                'smm_service_id' => $smmServiceId,
            ]);
            
            return null;
        }

        return $mapping['source_service_id'];
    }

    public function createManualMapping(
        string $sourceServiceId,
        string $smmServiceId,
        float $priceRatio = 1.0
    ): bool {
        try {
            $sourceServices = $this->sourceApi->getServices();
            $smmServices = $this->smmXApi->getServices();

            $sourceService = $this->findServiceById($sourceServices, $sourceServiceId);
            $smmService = $this->findServiceById($smmServices, $smmServiceId);

            if (!$sourceService || !$smmService) {
                $this->logger->error('Invalid service IDs for manual mapping', [
                    'source_service_id' => $sourceServiceId,
                    'smm_service_id' => $smmServiceId,
                    'source_found' => $sourceService !== null,
                    'smm_found' => $smmService !== null,
                ]);
                
                return false;
            }

            $mappingData = [
                'source_service_id' => $sourceServiceId,
                'smm_service_id' => $smmServiceId,
                'source_service_name' => $sourceService['name'] ?? '',
                'smm_service_name' => $smmService['name'] ?? '',
                'price_ratio' => $priceRatio,
                'is_active' => 1,
            ];

            $this->productMapping->createOrUpdate($mappingData);

            $this->logger->info('Manual mapping created', $mappingData);

            return true;
        } catch (\Exception $e) {
            $this->logger->error('Failed to create manual mapping', [
                'error' => $e->getMessage(),
                'source_service_id' => $sourceServiceId,
                'smm_service_id' => $smmServiceId,
            ]);

            return false;
        }
    }

    public function deactivateMapping(string $sourceServiceId, string $smmServiceId): bool
    {
        try {
            $mapping = $this->productMapping->findActiveMapping($sourceServiceId, $smmServiceId);
            
            if (!$mapping) {
                return false;
            }

            $result = $this->productMapping->deactivateMapping($mapping['id']);

            if ($result) {
                $this->logger->info('Mapping deactivated', [
                    'source_service_id' => $sourceServiceId,
                    'smm_service_id' => $smmServiceId,
                ]);
            }

            return $result;
        } catch (\Exception $e) {
            $this->logger->error('Failed to deactivate mapping', [
                'error' => $e->getMessage(),
                'source_service_id' => $sourceServiceId,
                'smm_service_id' => $smmServiceId,
            ]);

            return false;
        }
    }

    public function getAllActiveMappings(): array
    {
        return $this->productMapping->getAllActiveMappings();
    }

    private function findBestMatch(array $sourceService, array $smmServices): ?array
    {
        $sourceServiceName = strtolower($sourceService['name'] ?? '');
        $sourceServiceCategory = strtolower($sourceService['category'] ?? '');
        
        $bestMatch = null;
        $bestScore = 0;

        foreach ($smmServices as $smmService) {
            $smmServiceName = strtolower($smmService['name'] ?? '');
            $smmServiceCategory = strtolower($smmService['category'] ?? '');

            $score = $this->calculateSimilarityScore(
                $sourceServiceName,
                $smmServiceName,
                $sourceServiceCategory,
                $smmServiceCategory
            );

            if ($score > $bestScore && $score > 0.7) {
                $bestScore = $score;
                $bestMatch = $smmService;
            }
        }

        return $bestMatch;
    }

    private function calculateSimilarityScore(
        string $sourceName,
        string $smmName,
        string $sourceCategory,
        string $smmCategory
    ): float {
        $nameScore = $this->getStringSimilarity($sourceName, $smmName);
        $categoryScore = $this->getStringSimilarity($sourceCategory, $smmCategory);

        return ($nameScore * 0.8) + ($categoryScore * 0.2);
    }

    private function getStringSimilarity(string $str1, string $str2): float
    {
        if (empty($str1) || empty($str2)) {
            return 0;
        }

        return (float) similar_text($str1, $str2) / max(strlen($str1), strlen($str2));
    }

    private function calculatePriceRatio(float $sourcePrice, float $smmPrice): float
    {
        if ($smmPrice <= 0) {
            return 1.0;
        }

        return round($sourcePrice / $smmPrice, 4);
    }

    private function findServiceById(array $services, string $serviceId): ?array
    {
        foreach ($services as $service) {
            if ((string) $service['id'] === $serviceId || (string) $service['service'] === $serviceId) {
                return $service;
            }
        }

        return null;
    }
}