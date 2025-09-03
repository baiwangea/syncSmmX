<?php

declare(strict_types=1);

namespace SyncSmm\Http\Controller;

use React\Http\Message\Response;
use Psr\Http\Message\ServerRequestInterface;
use SyncSmm\ApplicationKernel;

class HealthController
{

    public function health(ServerRequestInterface $request): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], 
            json_encode(['status' => 'healthy', 'timestamp' => date('c')]));
    }

    public function status(ServerRequestInterface $request): Response
    {
        $kernel = ApplicationKernel::getInstance();
        if (!$kernel) {
            return new Response(500, ['Content-Type' => 'application/json'], 
                json_encode(['error' => 'Application kernel not available']));
        }
        
        $taskStatus = $kernel->getScheduler()->getTaskStatus();
        
        return new Response(200, ['Content-Type' => 'application/json'], 
            json_encode([
                'status' => 'running',
                'tasks' => $taskStatus,
                'timestamp' => date('c')
            ]));
    }

    public function stats(ServerRequestInterface $request): Response
    {
        $kernel = ApplicationKernel::getInstance();
        if (!$kernel) {
            return new Response(500, ['Content-Type' => 'application/json'], 
                json_encode(['error' => 'Application kernel not available']));
        }
        
        $services = $kernel->getServices();
        
        $stats = [
            'orders' => method_exists($services['order_sync'], 'getOrderStats') ? 
                $services['order_sync']->getOrderStats() : [],
            'balance' => method_exists($services['balance_check'], 'getLatestBalances') ? 
                $services['balance_check']->getLatestBalances() : [],
            'mappings' => method_exists($services['mapping'], 'getAllActiveMappings') ? 
                count($services['mapping']->getAllActiveMappings()) : 0,
            'uptime' => $kernel->getUptime(),
        ];

        return new Response(200, ['Content-Type' => 'application/json'], 
            json_encode($stats));
    }
}