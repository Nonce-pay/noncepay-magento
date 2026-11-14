<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * Client for the NoncePay HTTP API. Calls only the configured base URL.
 */
class Api
{
    public const VERSION = '0.1.1';

    /** @var string */
    private string $base;
    /** @var callable(string): array{0:int,1:string} HTTP status (0 when unreachable) and body (or the error) */
    private $transport;
    /** @var callable|null fn(string $path, string $url, array|string $response) */
    private $logger;

    /**
     * @param string $base
     * @param callable $transport
     * @param callable|null $logger
     */
    public function __construct(string $base, callable $transport, ?callable $logger = null)
    {
        $this->base = rtrim($base, '/');
        $this->transport = $transport;
        $this->logger = $logger;
    }

    /**
     * Create a payment link.
     *
     * @param array $query
     * @return array{link_id:string,payment_url:string,success_token:string}
     * @throws ApiException
     */
    public function createLink(array $query): array
    {
        $body = $this->get('/link/create/', $query);
        foreach (['link_id', 'payment_url', 'success_token'] as $field) {
            if (!isset($body[$field]) || !is_string($body[$field]) || $body[$field] === '') {
                throw new ApiException('NoncePay answered /link/create/ without ' . $field);
            }
        }
        if (!preg_match('/^[A-Za-z0-9-]{1,64}$/', $body['link_id'])
            || strpos($body['payment_url'], 'https://') !== 0
        ) {
            throw new ApiException('NoncePay answered /link/create/ with an unexpected link');
        }
        return $body;
    }

    /**
     * The status of a link: open, paid, expired or disabled.
     *
     * @param string $linkId
     * @return string
     * @throws ApiException
     */
    public function linkStatus(string $linkId): string
    {
        $body = $this->get('/link/' . rawurlencode($linkId) . '/');
        return isset($body['link_status']) && is_string($body['link_status']) ? $body['link_status'] : '';
    }

    /**
     * The PEM key that signs callbacks.
     *
     * @return string
     * @throws ApiException
     */
    public function publicKey(): string
    {
        $body = $this->get('/pubkey/');
        if (empty($body['pubkey']) || !is_string($body['pubkey'])) {
            throw new ApiException('NoncePay answered /pubkey/ without a key');
        }
        return $body['pubkey'];
    }

    /**
     * GET a route and decode its JSON answer.
     *
     * @param string $path
     * @param array $query
     * @return array
     * @throws ApiException
     */
    private function get(string $path, array $query = []): array
    {
        $url = $this->base . $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        [$code, $raw] = ($this->transport)($url);
        $body = json_decode((string) $raw, true);
        if ($this->logger) {
            $logged = is_array($body) ? $body : (string) $raw;
            if (is_array($logged) && isset($logged['success_token'])) {
                $logged['success_token'] = '[redacted]';
            }
            ($this->logger)($path, $url, $logged);
        }
        if ($code === 0) {
            throw new ApiException('NoncePay API unreachable: ' . $raw);
        }
        if (!is_array($body)) {
            throw new ApiException(sprintf('NoncePay API %s answered HTTP %d with a non-JSON body', $path, $code));
        }
        if ($code !== 200 || (isset($body['status']) && $body['status'] === 'error')) {
            $message = isset($body['error']) && is_string($body['error']) ? $body['error'] : 'HTTP ' . $code;
            throw new ApiException(sprintf('NoncePay API %s error (HTTP %d): %s', $path, $code, $message));
        }
        return $body;
    }
}
