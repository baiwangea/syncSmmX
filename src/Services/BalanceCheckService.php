<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use SyncSmm\Api\SourcePlatformApi;
use SyncSmm\Api\SmmXApi;
use SyncSmm\Models\BalanceLog;
use SyncSmm\Models\SyncLog;
use Psr\Log\LoggerInterface;

class BalanceCheckService
{
    private SourcePlatformApi $sourceApi;
    private SmmXApi $smmXApi;
    private BalanceLog $balanceLog;
    private SyncLog $syncLog;
    private LoggerInterface $logger;

    public function __construct(
        SourcePlatformApi $sourceApi,
        SmmXApi $smmXApi,
        BalanceLog $balanceLog,
        SyncLog $syncLog,
        LoggerInterface $logger
    ) {
        $this->sourceApi = $sourceApi;
        $this->smmXApi = $smmXApi;
        $this->balanceLog = $balanceLog;
        $this->syncLog = $syncLog;
        $this->logger = $logger;
    }

    public function checkAllBalances(): bool
    {
        $startTime = microtime(true);
        $processed = 0;
        $errors = [];

        try {
            $this->logger->info('Starting daily balance check');

            $results = [
                'source' => $this->checkSourceBalance(),
                'smm' => $this->checkSmmBalance(),
            ];

            foreach ($results as $platform => $result) {
                if ($result['success']) {
                    $processed++;
                    $this->logger->info("Balance check successful for {$platform}", [
                        'platform' => $platform,
                        'balance' => $result['balance'],
                        'currency' => $result['currency'],
                    ]);
                } else {
                    $errors[] = "{$platform}: {$result['error']}";
                    $this->logger->error("Balance check failed for {$platform}", [
                        'platform' => $platform,
                        'error' => $result['error'],
                    ]);
                }
            }

            $executionTime = microtime(true) - $startTime;
            $status = empty($errors) ? 'success' : 'partial';
            $message = empty($errors) ? 
                'All balance checks completed successfully' : 
                'Some balance checks failed: ' . implode('; ', $errors);

            $this->syncLog->logSync('balance_check', $status, $message, $processed, $executionTime);
            
            $this->logger->info('Daily balance check completed', [
                'processed' => $processed,
                'errors' => count($errors),
                'execution_time' => $executionTime,
            ]);

            return empty($errors);
        } catch (\Exception $e) {
            $executionTime = microtime(true) - $startTime;
            $this->syncLog->logSync('balance_check', 'error', $e->getMessage(), $processed, $executionTime);
            
            $this->logger->error('Daily balance check failed', [
                'error' => $e->getMessage(),
                'processed' => $processed,
                'execution_time' => $executionTime,
            ]);

            return false;
        }
    }

    public function checkSourceBalance(): array
    {
        try {
            $response = $this->sourceApi->getBalance();
            
            if (!isset($response['balance'])) {
                throw new \Exception('Invalid balance response format');
            }

            $balance = (float) $response['balance'];
            $currency = $response['currency'] ?? 'USD';

            $this->balanceLog->logBalance('source', $balance, $currency);

            return [
                'success' => true,
                'balance' => $balance,
                'currency' => $currency,
                'raw_response' => $response,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function checkSmmBalance(): array
    {
        try {
            $response = $this->smmXApi->getBalance();
            
            if (!isset($response['balance'])) {
                throw new \Exception('Invalid balance response format');
            }

            $balance = (float) $response['balance'];
            $currency = $response['currency'] ?? 'USD';

            $this->balanceLog->logBalance('smm', $balance, $currency);

            return [
                'success' => true,
                'balance' => $balance,
                'currency' => $currency,
                'raw_response' => $response,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function getBalanceHistory(string $platform, int $days = 30): array
    {
        return $this->balanceLog->getBalanceHistory($platform, $days);
    }

    public function getLatestBalances(): array
    {
        return [
            'source' => $this->balanceLog->getLatestBalance('source'),
            'smm' => $this->balanceLog->getLatestBalance('smm'),
        ];
    }

    public function checkLowBalanceAlert(float $threshold = 100.0): array
    {
        $balances = $this->getLatestBalances();
        $alerts = [];

        foreach ($balances as $platform => $balance) {
            if ($balance && $balance['balance'] < $threshold) {
                $alerts[] = [
                    'platform' => $platform,
                    'balance' => $balance['balance'],
                    'currency' => $balance['currency'],
                    'threshold' => $threshold,
                    'message' => "Low balance alert: {$platform} balance ({$balance['balance']} {$balance['currency']}) is below threshold ({$threshold})",
                ];

                $this->logger->warning('Low balance detected', [
                    'platform' => $platform,
                    'balance' => $balance['balance'],
                    'currency' => $balance['currency'],
                    'threshold' => $threshold,
                ]);
            }
        }

        return $alerts;
    }

    public function generateBalanceReport(int $days = 7): array
    {
        $platforms = ['source', 'smm'];
        $report = [];

        foreach ($platforms as $platform) {
            $history = $this->getBalanceHistory($platform, $days);
            $latest = $this->balanceLog->getLatestBalance($platform);

            if (empty($history)) {
                $report[$platform] = [
                    'status' => 'no_data',
                    'message' => 'No balance data available',
                ];
                continue;
            }

            $balances = array_column($history, 'balance');
            $minBalance = min($balances);
            $maxBalance = max($balances);
            $avgBalance = array_sum($balances) / count($balances);

            $firstBalance = end($history)['balance'];
            $lastBalance = $history[0]['balance'];
            $change = $lastBalance - $firstBalance;
            $changePercent = $firstBalance > 0 ? ($change / $firstBalance) * 100 : 0;

            $report[$platform] = [
                'status' => 'success',
                'current_balance' => $latest ? $latest['balance'] : null,
                'currency' => $latest ? $latest['currency'] : 'USD',
                'period_days' => $days,
                'records_count' => count($history),
                'min_balance' => $minBalance,
                'max_balance' => $maxBalance,
                'avg_balance' => round($avgBalance, 2),
                'change' => round($change, 2),
                'change_percent' => round($changePercent, 2),
                'trend' => $change > 0 ? 'increasing' : ($change < 0 ? 'decreasing' : 'stable'),
            ];
        }

        return $report;
    }

    public function shouldRunDailyCheck(): bool
    {
        $lastCheck = $this->syncLog->getLastSuccessfulSync('balance_check');
        
        if (!$lastCheck) {
            return true;
        }

        $lastCheckDate = date('Y-m-d', strtotime($lastCheck['created_at']));
        $today = date('Y-m-d');

        return $lastCheckDate !== $today;
    }
}