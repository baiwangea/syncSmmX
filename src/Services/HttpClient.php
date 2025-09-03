<?php

declare(strict_types=1);

namespace SyncSmm\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;

class HttpClient
{
    private Client $client;
    private array $defaultOptions;

    public function __construct(array $options = [])
    {
        $this->defaultOptions = array_merge([
            'timeout' => 30,
            'connect_timeout' => 10,
            'verify' => true,
            'headers' => [
                'User-Agent' => 'SyncSMM/1.0',
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ], $options);

        $this->client = new Client($this->defaultOptions);
    }

    public function get(string $url, array $options = []): array
    {
        return $this->request('GET', $url, $options);
    }

    public function post(string $url, array $data = [], array $options = []): array
    {
        $options['json'] = $data;
        return $this->request('POST', $url, $options);
    }

    public function put(string $url, array $data = [], array $options = []): array
    {
        $options['json'] = $data;
        return $this->request('PUT', $url, $options);
    }

    public function delete(string $url, array $options = []): array
    {
        return $this->request('DELETE', $url, $options);
    }

    public function request(string $method, string $url, array $options = []): array
    {
        try {
            $response = $this->client->request($method, $url, $options);
            return $this->parseResponse($response);
        } catch (RequestException $e) {
            throw new HttpClientException(
                "HTTP request failed: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        } catch (GuzzleException $e) {
            throw new HttpClientException(
                "HTTP client error: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    private function parseResponse(ResponseInterface $response): array
    {
        $body = $response->getBody()->getContents();
        
        if (empty($body)) {
            return [
                'status_code' => $response->getStatusCode(),
                'headers' => $response->getHeaders(),
                'data' => null,
            ];
        }

        $decoded = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new HttpClientException(
                "Invalid JSON response: " . json_last_error_msg()
            );
        }

        return [
            'status_code' => $response->getStatusCode(),
            'headers' => $response->getHeaders(),
            'data' => $decoded,
        ];
    }

    public function setDefaultHeader(string $name, string $value): void
    {
        $this->defaultOptions['headers'][$name] = $value;
        $this->client = new Client($this->defaultOptions);
    }

    public function setTimeout(int $timeout): void
    {
        $this->defaultOptions['timeout'] = $timeout;
        $this->client = new Client($this->defaultOptions);
    }
}

class HttpClientException extends \Exception
{
}