<?php

declare(strict_types=1);

namespace SyncSmm\Api;

use SyncSmm\Config\Config;
use SyncSmm\Services\HttpClient;
use SyncSmm\Services\HttpClientException;

class SourcePlatformApi
{
    private HttpClient $httpClient;
    private string $baseUrl;
    private string $apiKey;
    private string $apiSecret;

    public function __construct()
    {
        $config = Config::get('source_api');
        
        $this->baseUrl = $config['base_url'];
        $this->apiKey = $config['key'];
        $this->apiSecret = $config['secret'];
        
        $this->httpClient = new HttpClient([
            'timeout' => $config['timeout'],
            'base_uri' => $this->baseUrl,
        ]);
    }

    public function getOrders(int $limit = 100, int $offset = 0): array
    {
        try {
            $params = [
                'action' => 'orders',
                'key' => $this->apiKey,
                'limit' => $limit,
                'offset' => $offset,
            ];

            $response = $this->httpClient->post('/', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SourcePlatformApiException("Failed to get orders: {$e->getMessage()}", 0, $e);
        }
    }

    public function getOrderStatus(string $orderId): array
    {
        try {
            $params = [
                'action' => 'status',
                'key' => $this->apiKey,
                'order' => $orderId,
            ];

            $response = $this->httpClient->post('/', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SourcePlatformApiException("Failed to get order status: {$e->getMessage()}", 0, $e);
        }
    }

    public function getServices(): array
    {
        try {
            $params = [
                'action' => 'services',
                'key' => $this->apiKey,
            ];

            $response = $this->httpClient->post('/', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SourcePlatformApiException("Failed to get services: {$e->getMessage()}", 0, $e);
        }
    }

    public function updateOrderStatus(string $orderId, string $status): array
    {
        try {
            $params = [
                'action' => 'update_order',
                'key' => $this->apiKey,
                'order' => $orderId,
                'status' => $status,
            ];

            $response = $this->httpClient->post('/', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SourcePlatformApiException("Failed to update order status: {$e->getMessage()}", 0, $e);
        }
    }

    public function updateServicePrice(string $serviceId, float $price): array
    {
        try {
            $params = [
                'action' => 'update_price',
                'key' => $this->apiKey,
                'service' => $serviceId,
                'price' => $price,
            ];

            $response = $this->httpClient->post('/', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SourcePlatformApiException("Failed to update service price: {$e->getMessage()}", 0, $e);
        }
    }

    public function getBalance(): array
    {
        try {
            $params = [
                'action' => 'balance',
                'key' => $this->apiKey,
            ];

            $response = $this->httpClient->post('/', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SourcePlatformApiException("Failed to get balance: {$e->getMessage()}", 0, $e);
        }
    }

    private function handleResponse(array $response): array
    {
        if ($response['status_code'] !== 200) {
            throw new SourcePlatformApiException(
                "HTTP Error {$response['status_code']}"
            );
        }

        $data = $response['data'];
        
        if (isset($data['error'])) {
            throw new SourcePlatformApiException("API Error: {$data['error']}");
        }

        return $data;
    }

    private function generateSignature(array $params): string
    {
        ksort($params);
        $string = http_build_query($params) . $this->apiSecret;
        return hash('sha256', $string);
    }
}

class SourcePlatformApiException extends \Exception
{
}