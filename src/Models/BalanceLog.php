<?php

declare(strict_types=1);

namespace SyncSmm\Models;

class BalanceLog extends BaseModel
{
    protected string $table = 'balance_logs';

    public function logBalance(string $platform, float $balance, string $currency = 'USD'): int
    {
        return $this->create([
            'platform' => $platform,
            'balance' => $balance,
            'currency' => $currency,
            'check_date' => date('Y-m-d'),
        ]);
    }

    public function getLatestBalance(string $platform): ?array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE platform = ? 
                ORDER BY check_date DESC, created_at DESC 
                LIMIT 1";
        $result = $this->db->fetchAssociative($sql, [$platform]);
        
        return $result ?: null;
    }

    public function getBalanceHistory(string $platform, int $days = 30): array
    {
        $sql = "SELECT * FROM {$this->table} 
                WHERE platform = ? AND check_date >= date('now', '-{$days} days')
                ORDER BY check_date DESC";
        
        return $this->db->fetchAllAssociative($sql, [$platform]);
    }

    public function create(array $data): int
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        // 不添加 updated_at 字段，因为余额日志是只读记录
        
        $fields = array_keys($data);
        $placeholders = array_fill(0, count($fields), '?');
        
        $sql = sprintf(
            "INSERT INTO %s (%s) VALUES (%s)",
            $this->table,
            implode(', ', $fields),
            implode(', ', $placeholders)
        );

        $this->db->executeStatement($sql, array_values($data));
        
        return (int) $this->db->lastInsertId();
    }
}