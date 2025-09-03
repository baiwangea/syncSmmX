<?php

declare(strict_types=1);

namespace SyncSmm\Scheduler;

use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use SyncSmm\Config\Config;
use Psr\Log\LoggerInterface;

class TaskScheduler
{
    private LoopInterface $loop;
    private LoggerInterface $logger;
    private array $tasks = [];
    private array $timers = [];

    public function __construct(LoopInterface $loop, LoggerInterface $logger)
    {
        $this->loop = $loop;
        $this->logger = $logger;
    }

    public function addPeriodicTask(string $name, callable $callback, int $intervalSeconds): void
    {
        $this->tasks[$name] = [
            'callback' => $callback,
            'interval' => $intervalSeconds,
            'last_run' => null,
            'total_runs' => 0,
            'last_error' => null,
        ];

        $this->logger->info("Scheduled periodic task: {$name}", [
            'interval' => $intervalSeconds,
        ]);
    }

    public function addDailyTask(string $name, callable $callback, string $time = '00:00'): void
    {
        $this->tasks[$name] = [
            'callback' => $callback,
            'time' => $time,
            'type' => 'daily',
            'last_run' => null,
            'total_runs' => 0,
            'last_error' => null,
        ];

        $this->logger->info("Scheduled daily task: {$name}", [
            'time' => $time,
        ]);
    }

    public function start(): void
    {
        $this->logger->info('Starting task scheduler');

        foreach ($this->tasks as $name => $task) {
            if (isset($task['type']) && $task['type'] === 'daily') {
                $this->scheduleDailyTask($name, $task);
            } else {
                $this->schedulePeriodicTask($name, $task);
            }
        }

        $this->scheduleTaskMonitor();
    }

    public function stop(): void
    {
        $this->logger->info('Stopping task scheduler');

        foreach ($this->timers as $timer) {
            $this->loop->cancelTimer($timer);
        }

        $this->timers = [];
    }

    private function schedulePeriodicTask(string $name, array $task): void
    {
        $timer = $this->loop->addPeriodicTimer($task['interval'], function() use ($name, $task) {
            $this->executeTask($name, $task);
        });

        $this->timers[$name] = $timer;
    }

    private function scheduleDailyTask(string $name, array $task): void
    {
        $checkTimer = $this->loop->addPeriodicTimer(60, function() use ($name, $task) {
            if ($this->shouldRunDailyTask($task['time'])) {
                if (!$this->hasRunToday($name)) {
                    $this->executeTask($name, $task);
                }
            }
        });

        $this->timers[$name] = $checkTimer;
    }

    private function scheduleTaskMonitor(): void
    {
        $monitorTimer = $this->loop->addPeriodicTimer(300, function() {
            $this->logTaskStatistics();
        });

        $this->timers['_monitor'] = $monitorTimer;
    }

    private function executeTask(string $name, array $task): void
    {
        $startTime = microtime(true);

        try {
            $this->logger->info("Executing task: {$name}");

            $callback = $task['callback'];
            $result = $callback();

            $executionTime = microtime(true) - $startTime;
            $this->tasks[$name]['last_run'] = time();
            $this->tasks[$name]['total_runs']++;
            $this->tasks[$name]['last_error'] = null;

            $this->logger->info("Task completed: {$name}", [
                'execution_time' => round($executionTime, 3),
                'result' => $result ? 'success' : 'failed',
                'total_runs' => $this->tasks[$name]['total_runs'],
            ]);
        } catch (\Throwable $e) {
            $executionTime = microtime(true) - $startTime;
            $this->tasks[$name]['last_error'] = [
                'message' => $e->getMessage(),
                'time' => time(),
            ];

            $this->logger->error("Task failed: {$name}", [
                'error' => $e->getMessage(),
                'execution_time' => round($executionTime, 3),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }

    private function shouldRunDailyTask(string $time): bool
    {
        [$hour, $minute] = explode(':', $time);
        $currentHour = (int) date('H');
        $currentMinute = (int) date('i');

        return $currentHour === (int) $hour && $currentMinute === (int) $minute;
    }

    private function hasRunToday(string $taskName): bool
    {
        $lastRun = $this->tasks[$taskName]['last_run'] ?? null;
        
        if (!$lastRun) {
            return false;
        }

        return date('Y-m-d', $lastRun) === date('Y-m-d');
    }

    private function logTaskStatistics(): void
    {
        $stats = [];

        foreach ($this->tasks as $name => $task) {
            $stats[$name] = [
                'total_runs' => $task['total_runs'],
                'last_run' => $task['last_run'] ? date('Y-m-d H:i:s', $task['last_run']) : 'never',
                'has_error' => $task['last_error'] !== null,
                'last_error' => $task['last_error']['message'] ?? null,
            ];
        }

        $this->logger->info('Task scheduler statistics', $stats);
    }

    public function getTaskStatus(): array
    {
        $status = [];

        foreach ($this->tasks as $name => $task) {
            $status[$name] = [
                'total_runs' => $task['total_runs'],
                'last_run' => $task['last_run'],
                'last_run_formatted' => $task['last_run'] ? date('Y-m-d H:i:s', $task['last_run']) : null,
                'has_error' => $task['last_error'] !== null,
                'last_error' => $task['last_error'],
                'type' => $task['type'] ?? 'periodic',
                'interval' => $task['interval'] ?? null,
                'time' => $task['time'] ?? null,
            ];
        }

        return $status;
    }

    public function restartTask(string $name): bool
    {
        if (!isset($this->tasks[$name])) {
            return false;
        }

        if (isset($this->timers[$name])) {
            $this->loop->cancelTimer($this->timers[$name]);
        }

        $task = $this->tasks[$name];

        if (isset($task['type']) && $task['type'] === 'daily') {
            $this->scheduleDailyTask($name, $task);
        } else {
            $this->schedulePeriodicTask($name, $task);
        }

        $this->logger->info("Task restarted: {$name}");

        return true;
    }
}