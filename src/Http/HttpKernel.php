<?php

declare(strict_types=1);

namespace SyncSmm\Http;

use React\Socket\Server;
use React\Http\Server as HttpServer;
use React\Http\Message\Response;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use React\EventLoop\LoopInterface;

class HttpKernel
{
    private HttpServer $httpServer;
    private LoggerInterface $logger;
    private LoopInterface $loop;
    private array $routes = [];

    public function __construct(LoopInterface $loop, LoggerInterface $logger)
    {
        $this->loop = $loop;
        $this->logger = $logger;
        
        $this->httpServer = new HttpServer(function (ServerRequestInterface $request) {
            return $this->handle($request);
        });
    }

    public function listen(string $address = '127.0.0.1:8080'): void
    {
        $socket = new Server($address, $this->loop);
        $this->httpServer->listen($socket);
        
        $this->logger->info("HTTP server started on {$address}");
    }

    public function addRoute(string $path, callable $handler): void
    {
        $this->routes[$path] = $handler;
    }

    private function handle(ServerRequestInterface $request): Response
    {
        $path = $request->getUri()->getPath();
        
        if (isset($this->routes[$path])) {
            try {
                return ($this->routes[$path])($request);
            } catch (\Throwable $e) {
                $this->logger->error('Route handler error', [
                    'path' => $path,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ]);
                
                return new Response(500, ['Content-Type' => 'application/json'], 
                    json_encode(['error' => 'Internal Server Error']));
            }
        }
        
        return new Response(404, ['Content-Type' => 'application/json'], 
            json_encode(['error' => 'Not Found']));
    }
}