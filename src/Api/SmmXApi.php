<?php

declare(strict_types=1);

namespace SyncSmm\Api;

use SyncSmm\Config\Config;
use SyncSmm\Services\HttpClient;
use SyncSmm\Services\HttpClientException;

class SmmXApi
{
    private HttpClient $httpClient;
    private string $baseUrl;
    private string $apiKey;

    public function __construct()
    {
        $config = Config::get('smm_api');
        
        $this->baseUrl = $config['base_url'];
        $this->apiKey = $config['key'];
        
        $this->httpClient = new HttpClient([
            'timeout' => $config['timeout'],
            'base_uri' => $this->baseUrl,
        ]);
    }

    public function getServices(): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'services',
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to get services: {$e->getMessage()}", 0, $e);
        }
    }

    public function addOrder(string $serviceId, string $link, int $quantity, array $additionalParams = []): array
    {
        try {
            $params = array_merge([
                'key' => $this->apiKey,
                'action' => 'add',
                'service' => $serviceId,
                'link' => $link,
                'quantity' => $quantity,
            ], $additionalParams);

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to add order: {$e->getMessage()}", 0, $e);
        }
    }

    public function getOrderStatus(string $orderId): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'status',
                'order' => $orderId,
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to get order status: {$e->getMessage()}", 0, $e);
        }
    }

    public function getMultipleOrderStatus(array $orderIds): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'status',
                'orders' => implode(',', $orderIds),
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to get multiple order status: {$e->getMessage()}", 0, $e);
        }
    }

    public function getBalance(): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'balance',
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to get balance: {$e->getMessage()}", 0, $e);
        }
    }

    public function cancelOrder(string $orderId): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'cancel',
                'order' => $orderId,
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to cancel order: {$e->getMessage()}", 0, $e);
        }
    }

    public function refillOrder(string $orderId): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'refill',
                'order' => $orderId,
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to refill order: {$e->getMessage()}", 0, $e);
        }
    }

    public function createRefill(string $orderId): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'create_refill',
                'order' => $orderId,
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to create refill: {$e->getMessage()}", 0, $e);
        }
    }

    public function getRefillStatus(string $refillId): array
    {
        try {
            $params = [
                'key' => $this->apiKey,
                'action' => 'refill_status',
                'refill' => $refillId,
            ];

            $response = $this->httpClient->post('/v2', $params);
            
            return $this->handleResponse($response);
        } catch (HttpClientException $e) {
            throw new SmmXApiException("Failed to get refill status: {$e->getMessage()}", 0, $e);
        }
    }

    private function handleResponse(array $response): array
    {
        if ($response['status_code'] !== 200) {
            throw new SmmXApiException(
                "HTTP Error {$response['status_code']}"
            );
        }

        $data = $response['data'];
        
        if (isset($data['error'])) {
            throw new SmmXApiException("API Error: {$data['error']}");
        }

        return $data;
    }
}

class SmmXApiException extends \Exception
{
}