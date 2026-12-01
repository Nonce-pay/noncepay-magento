<?php

declare(strict_types=1);

namespace NoncePay\Payment\Test\Unit\Support;

use NoncePay\Payment\Core\Api;

/**
 * A transport answering NoncePay routes from canned responses, recording every URL and JSON body sent.
 */
final class FakeApi
{
    /** @var string[] */
    public array $calls = [];
    /** @var array<int,string|null> the JSON body of each call, null for a GET */
    public array $bodies = [];
    /** @var array<string,array{0:int,1:string}> path prefix => response */
    public array $responses = [];
    /** @var array[] what the API logger received */
    public array $logged = [];
    private int $created = 0;

    public function api(): Api
    {
        return new Api('https://api.test', function (string $url, ?string $body = null): array {
            $this->calls[] = $url;
            $this->bodies[] = $body;
            $path = (string) parse_url($url, PHP_URL_PATH);
            foreach ($this->responses as $prefix => $response) {
                if (strpos($path, $prefix) === 0) {
                    return $response;
                }
            }
            if ($path === '/v2/checkouts' && $body !== null) {
                $this->created++;
                $id = sprintf('chk_%022d', $this->created);
                return [201, json_encode([
                    'object' => 'checkout',
                    'id' => $id,
                    'status' => 'open',
                    'url' => 'https://checkout.noncepay.app/?id=00000000-0000-4000-8000-' . sprintf('%012d', $this->created),
                    'success_token' => 'token-' . $this->created,
                ])];
            }
            if (strpos($path, '/v2/checkouts/') === 0) {
                return [200, json_encode(['object' => 'checkout', 'status' => 'open'])];
            }
            if (strpos($path, '/link/') === 0) {
                return [200, json_encode(['status' => 'success', 'link_status' => 'open'])];
            }
            return [404, json_encode(['error' => ['code' => 'not_found', 'message' => 'Not found', 'param' => null]])];
        }, function (string $path, string $url, $response): void {
            $this->logged[] = $response;
        });
    }

    public function body(int $index): array
    {
        return (array) json_decode((string) $this->bodies[$index], true);
    }

    public function count(string $path): int
    {
        return count(array_filter($this->calls, fn ($url) => parse_url($url, PHP_URL_PATH) === $path));
    }
}
