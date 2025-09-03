<?php

declare(strict_types=1);

namespace SyncSmm\Models;

class Order extends BaseModel
{
    protected string $table = 'orders';

    public function findByOrderId(string $orderId): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE order_id = ?";
        $result = $this->db->fetchAssociative($sql, [$orderId]);
        
        return $result ?: null;
    }

    public function findBySourceOrderId(string $sourceOrderId): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE source_order_id = ?";
        $result = $this->db->fetchAssociative($sql, [$sourceOrderId]);
        
        return $result ?: null;
    }

    public function findBySmmOrderId(string $smmOrderId): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE smm_order_id = ?";
        $result = $this->db->fetchAssociative($sql, [$smmOrderId]);
        
        return $result ?: null;
    }

    public function findPendingOrders(int $limit = 100): array
    {
        return $this->findBy(
            ['status' => 'pending'],
            ['created_at' => 'ASC'],
            $limit
        );
    }

    public function findOrdersNeedingStatusUpdate(int $limit = 100): array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE smm_order_id IS NOT NULL 
                AND status NOT IN ('completed', 'cancelled', 'refunded')
                ORDER BY updated_at ASC 
                LIMIT ?";
        
        return $this->db->fetchAllAssociative($sql, [$limit]);
    }

    public function updateStatus(int $id, string $status, array $additionalData = []): bool
    {
        $data = array_merge($additionalData, ['status' => $status]);
        return $this->update($id, $data);
    }

    public function updateSourceStatus(int $id, string $sourceStatus): bool
    {
        return $this->update($id, ['source_status' => $sourceStatus]);
    }

    public function updateSmmStatus(int $id, string $smmStatus): bool
    {
        return $this->update($id, ['smm_status' => $smmStatus]);
    }
}