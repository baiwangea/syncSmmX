<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use SyncSmm\ApplicationKernel;
use SyncSmm\Http\HttpKernel;
use SyncSmm\Http\Routes;

$app = new ApplicationKernel();
$loop = $app->getLoop();
$logger = $app->getLogger();

// Setup HTTP server only if not in testing environment
if (\SyncSmm\Config\Config::get('app.env') !== 'testing') {
    // Create HTTP kernel
    $httpKernel = new HttpKernel($loop, $logger);
    
    // Register routes
    Routes::register($httpKernel);
    
    // Start HTTP server
    $httpServerAddress = \SyncSmm\Config\Config::get('http.server_address', '127.0.0.1:8080');
    $httpKernel->listen($httpServerAddress);
}

// Handle CLI commands
if (php_sapi_name() === 'cli') {
    if (isset($argv[1])) {
        switch ($argv[1]) {
            case 'task':
                if (isset($argv[2])) {
                    $result = $app->runTask($argv[2]);
                    exit($result ? 0 : 1);
                } else {
                    fwrite(STDERR, "Error: Task name not specified\n");
                    fwrite(STDERR, "Usage: php app.php task <task_name>\n");
                    exit(1);
                }
            case 'start':
                $app->run();
                break;
            case 'help':
                echo "Available commands:\n";
                echo "  start           Start the application\n";
                echo "  task <task>     Run a specific task\n";
                echo "  help            Show this help\n";
                exit(0);
            default:
                fwrite(STDERR, "Unknown command: " . $argv[1] . "\n");
                fwrite(STDERR, "Use 'php app.php help' for available commands\n");
                exit(1);
        }
    } else {
        $app->run();
    }
}