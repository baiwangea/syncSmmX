<?php

declare(strict_types=1);

namespace SyncSmm\Models;

class ProductMapping extends BaseModel
{
    protected string $table = 'product_mappings';

    public function findBySourceServiceId(string $sourceServiceId): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE source_service_id = ? AND is_active = 1";
        $result = $this->db->fetchAssociative($sql, [$sourceServiceId]);
        
        return $result ?: null;
    }

    public function findBySmmServiceId(string $smmServiceId): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE smm_service_id = ? AND is_active = 1";
        $result = $this->db->fetchAssociative($sql, [$smmServiceId]);
        
        return $result ?: null;
    }

    public function findActiveMapping(string $sourceServiceId, string $smmServiceId): ?array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE source_service_id = ? AND smm_service_id = ? AND is_active = 1";
        $result = $this->db->fetchAssociative($sql, [$sourceServiceId, $smmServiceId]);
        
        return $result ?: null;
    }

    public function getAllActiveMappings(): array
    {
        return $this->findBy(['is_active' => 1], ['created_at' => 'ASC']);
    }

    public function createOrUpdate(array $data): int
    {
        $existing = $this->findActiveMapping($data['source_service_id'], $data['smm_service_id']);
        
        if ($existing) {
            $this->update($existing['id'], $data);
            return $existing['id'];
        } else {
            return $this->create($data);
        }
    }

    public function deactivateMapping(int $id): bool
    {
        return $this->update($id, ['is_active' => 0]);
    }

    public function getMappedSmmServiceId(string $sourceServiceId): ?string
    {
        $mapping = $this->findBySourceServiceId($sourceServiceId);
        return $mapping ? $mapping['smm_service_id'] : null;
    }

    public function getMappedSourceServiceId(string $smmServiceId): ?string
    {
        $mapping = $this->findBySmmServiceId($smmServiceId);
        return $mapping ? $mapping['source_service_id'] : null;
    }
}