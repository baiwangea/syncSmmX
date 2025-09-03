<?php

declare(strict_types=1);

namespace SyncSmm\Models;

class SyncLog extends BaseModel
{
    protected string $table = 'sync_logs';

    public function logSync(string $syncType, string $status, string $message = '', int $recordsProcessed = 0, float $executionTime = 0.0): int
    {
        return $this->create([
            'sync_type' => $syncType,
            'status' => $status,
            'message' => $message,
            'records_processed' => $recordsProcessed,
            'execution_time' => $executionTime,
        ]);
    }

    public function getRecentLogs(string $syncType = null, int $limit = 100): array
    {
        $criteria = $syncType ? ['sync_type' => $syncType] : [];
        
        return $this->findBy(
            $criteria,
            ['created_at' => 'DESC'],
            $limit
        );
    }

    public function getLastSuccessfulSync(string $syncType): ?array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE sync_type = ? AND status = 'success' 
                ORDER BY created_at DESC 
                LIMIT 1";
        $result = $this->db->fetchAssociative($sql, [$syncType]);
        
        return $result ?: null;
    }
}