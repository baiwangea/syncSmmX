<?php

declare(strict_types=1);

namespace SyncSmm\Http;

use SyncSmm\Http\Controller\HealthController;

class Routes
{
    public static function register(HttpKernel $httpKernel): void
    {
        // Create controller with required dependencies
        $controller = new HealthController();
        
        // Register routes
        $httpKernel->addRoute('/health', [$controller, 'health']);
        $httpKernel->addRoute('/status', [$controller, 'status']);
        $httpKernel->addRoute('/stats', [$controller, 'stats']);
    }
}