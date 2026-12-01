<?php

declare(strict_types=1);

namespace NoncePay\Payment\Core;

/**
 * Client for the NoncePay HTTP API. Calls only the configured base URL.
 */
class Api
{
    public const VERSION = '0.2.0';
    public const CHECKOUT_ID = '/^chk_[A-Za-z0-9]{1,60}$/';

    /** @var string */
    private string $base;
    /** @var callable(string, string|null): array{0:int,1:string} URL, JSON body (null for a GET) => status, body */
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
     * Create a checkout, the hosted payment page of an order.
     *
     * @param array $body
     * @return array{id:string,url:string,success_token:string}
     * @throws ApiException
     */
    public function createCheckout(array $body): array
    {
        $checkout = $this->request('/v2/checkouts', $body);
        foreach (['id', 'url', 'success_token'] as $field) {
            if (!isset($checkout[$field]) || !is_string($checkout[$field]) || $checkout[$field] === '') {
                throw new ApiException('NoncePay answered /v2/checkouts without ' . $field);
            }
        }
        if (!preg_match(self::CHECKOUT_ID, $checkout['id']) || strpos($checkout['url'], 'https://') !== 0) {
            throw new ApiException('NoncePay answered /v2/checkouts with an unexpected checkout');
        }
        return $checkout;
    }

    /**
     * The status of a checkout: open, paid, expired or disabled.
     *
     * @param string $checkoutId
     * @return string
     * @throws ApiException
     */
    public function checkoutStatus(string $checkoutId): string
    {
        $body = $this->request('/v2/checkouts/' . rawurlencode($checkoutId));
        return isset($body['status']) && is_string($body['status']) ? $body['status'] : '';
    }

    /**
     * The status of a v1 payment link (orders placed before 0.2.0): open, paid, expired or disabled.
     *
     * @param string $linkId
     * @return string
     * @throws ApiException
     */
    public function linkStatus(string $linkId): string
    {
        $body = $this->request('/link/' . rawurlencode($linkId) . '/');
        return isset($body['link_status']) && is_string($body['link_status']) ? $body['link_status'] : '';
    }

    /**
     * The PEM key that signs callbacks and events.
     *
     * @return string
     * @throws ApiException
     */
    public function publicKey(): string
    {
        $body = $this->request('/v2/public-key');
        if (empty($body['pem']) || !is_string($body['pem'])) {
            throw new ApiException('NoncePay answered /v2/public-key without a key');
        }
        return $body['pem'];
    }

    /**
     * GET a route, or POST $body as JSON, and decode the JSON answer.
     *
     * @param string $path
     * @param array|null $body
     * @return array
     * @throws ApiException
     */
    private function request(string $path, ?array $body = null): array
    {
        $url = $this->base . $path;
        [$code, $raw] = ($this->transport)($url, $body === null ? null : (string) json_encode($body));
        $answer = json_decode((string) $raw, true);
        if ($this->logger) {
            $logged = is_array($answer) ? $answer : (string) $raw;
            if (is_array($logged) && isset($logged['success_token'])) {
                $logged['success_token'] = '[redacted]';
            }
            ($this->logger)($path, $url, $logged);
        }
        if ($code === 0) {
            throw new ApiException('NoncePay API unreachable: ' . $raw);
        }
        if (!is_array($answer)) {
            throw new ApiException(sprintf('NoncePay API %s answered HTTP %d with a non-JSON body', $path, $code));
        }
        if ($code < 200 || $code > 299 || (isset($answer['status']) && $answer['status'] === 'error')) {
            throw new ApiException(
                sprintf('NoncePay API %s error (HTTP %d): %s', $path, $code, self::error($answer, $code))
            );
        }
        return $answer;
    }

    /**
     * The error of a v2 ({error: {code, message, param}}) or v1 ({error: "..."}) answer.
     *
     * @param array $answer
     * @param int $code
     * @return string
     */
    private static function error(array $answer, int $code): string
    {
        $error = $answer['error'] ?? null;
        if (is_string($error)) {
            return $error;
        }
        if (is_array($error) && isset($error['message']) && is_string($error['message'])) {
            $param = isset($error['param']) && is_string($error['param']) ? ' (' . $error['param'] . ')' : '';
            return (is_string($error['code'] ?? null) ? $error['code'] . ': ' : '') . $error['message'] . $param;
        }
        return 'HTTP ' . $code;
    }
}
