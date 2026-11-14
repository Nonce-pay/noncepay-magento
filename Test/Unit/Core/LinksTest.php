<?php

declare(strict_types=1);

namespace NoncePay\Payment\Test\Unit\Core;

use NoncePay\Payment\Core\ApiException;
use NoncePay\Payment\Core\Links;
use NoncePay\Payment\Core\Settings;
use NoncePay\Payment\Test\Unit\Support\FakeApi;
use NoncePay\Payment\Test\Unit\Support\MemoryStore;
use PHPUnit\Framework\TestCase;

final class LinksTest extends TestCase
{
    private const NOW = 1700000000;

    private MemoryStore $store;
    private FakeApi $fake;

    protected function setUp(): void
    {
        $this->store = new MemoryStore();
        $this->fake = new FakeApi();
    }

    private function links(array $settings = [], int $now = self::NOW): Links
    {
        $params = array_merge([
            'address_evm' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266',
            'address_tron' => 'TJzXZQhbhJB3dA2TmxmvyPxk2nKsmZ6yWf',
            'coins' => 'trc20/usdt,bep20/usdt',
            'store_name' => 'Acme <Store>',
            'logo_url' => 'https://acme.test/logo.png',
            'tolerance' => '0.5',
        ], $settings);
        return new Links(Settings::fromParams($params), $this->store, $this->fake->api(), $now);
    }

    private function order(array $overrides = []): array
    {
        return array_merge([
            'id' => 42,
            'total' => '49.9000',
            'currency' => 'USD',
            'description' => 'Order #000000042',
            'callback_url' => 'https://shop.acme.test/noncepay/payment/callback/?order_id=42',
            'return_url' => 'https://shop.acme.test/noncepay/payment/return/',
            'pending_lifetime' => 480,
        ], $overrides);
    }

    public function testCreatesAPaymentLinkForTheOrder(): void
    {
        $url = $this->links()->paymentUrl($this->order());

        $this->assertSame('https://noncepay.app/pay/?id=00000000-0000-4000-8000-000000000001', $url);
        $this->assertSame('/link/create/', parse_url($this->fake->calls[0], PHP_URL_PATH));
        $this->assertSame([
            'kind' => 'payment',
            'value' => '49.9',
            'currency' => 'usd',
            'address_evm' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266',
            'address_tron' => 'TJzXZQhbhJB3dA2TmxmvyPxk2nKsmZ6yWf',
            'coins' => 'trc20/usdt,bep20/usdt',
            'callback' => 'https://shop.acme.test/noncepay/payment/callback/?order_id=42',
            'json' => '1',
            'redirect_url' => 'https://shop.acme.test/noncepay/payment/return/',
            'item_description' => 'Order #000000042',
            'merchant_name' => 'Acme <Store>',
            'logo_url' => 'https://acme.test/logo.png',
            'expire_at' => (string) (self::NOW + 7 * 3600),
            'tolerance' => '0.5',
        ], $this->fake->query(0));

        $row = $this->store->links[0];
        $this->assertSame([42, 'token-1', '49.9', 'USD', '0.5', 'open'], [
            $row['order_id'], $row['success_token'], $row['amount'], $row['currency'], $row['tolerance'], $row['status'],
        ]);
    }

    public function testNeverLogsTheSuccessToken(): void
    {
        $this->links()->paymentUrl($this->order());
        $this->assertSame('[redacted]', $this->fake->logged[0]['success_token']);
    }

    public function testOmitsAZeroTolerance(): void
    {
        $this->links(['tolerance' => '0'])->paymentUrl($this->order());
        $this->assertArrayNotHasKey('tolerance', $this->fake->query(0));
    }

    public function testReusesTheOpenLinkOnReload(): void
    {
        $first = $this->links()->paymentUrl($this->order());
        $second = $this->links([], self::NOW + 1800)->paymentUrl($this->order());
        $this->assertSame($first, $second);
        $this->assertSame(1, $this->fake->count('/link/create/'));
    }

    public function testCreatesANewLinkWhenTheOldOneIsAboutToExpireOrWasDisabled(): void
    {
        $this->links()->paymentUrl($this->order());
        $this->links([], self::NOW + 7 * 3600 - 1800)->paymentUrl($this->order());
        $this->assertSame(2, $this->fake->count('/link/create/'));

        $this->fake->responses['/link/0'] = [200, json_encode(['status' => 'success', 'link_status' => 'disabled'])];
        $this->links([], self::NOW + 7 * 3600 - 1800)->paymentUrl($this->order());
        $this->assertSame(3, $this->fake->count('/link/create/'));
    }

    public function testKeepsTheStoredLinkWhenItsStatusCannotBeRead(): void
    {
        $first = $this->links()->paymentUrl($this->order());
        $this->fake->responses['/link/0'] = [0, 'timeout'];
        $this->assertSame($first, $this->links()->paymentUrl($this->order()));
    }

    public function testRefusesACurrencyNoncePayCannotPrice(): void
    {
        $this->expectException(ApiException::class);
        try {
            $this->links()->paymentUrl($this->order(['currency' => 'XAF']));
        } finally {
            $this->assertSame([], $this->fake->calls);
        }
    }

    public function testRefusesWhenMisconfigured(): void
    {
        $this->expectException(ApiException::class);
        $this->links(['address_evm' => '', 'address_tron' => ''])->paymentUrl($this->order());
    }

    public function testStoresNothingWhenTheApiFails(): void
    {
        $this->fake->responses['/link/create/'] = [400, json_encode(['status' => 'error', 'error' => 'You must provide a valid currency'])];
        try {
            $this->links()->paymentUrl($this->order());
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertStringContainsString('You must provide a valid currency', $e->getMessage());
        }
        $this->assertSame([], $this->store->links);
    }

    public function testFindsTheReturningLinkOnlyWithItsToken(): void
    {
        $this->links()->paymentUrl($this->order());
        $linkId = $this->store->links[0]['link_id'];
        $this->assertSame(42, $this->links()->returningLink($linkId, 'token-1')['order_id']);
        $this->assertNull($this->links()->returningLink($linkId, 'forged'));
        $this->assertNull($this->links()->returningLink($linkId, ''));
        $this->assertNull($this->links()->returningLink('unknown', 'token-1'));
    }

    public function testTheLinkEndsAnHourBeforeMagentoCancelsThePendingOrder(): void
    {
        $this->assertSame(7 * 3600, Links::linkLifetime(480));
        $this->assertSame(2 * 3600, Links::linkLifetime(60), 'never shorter than two hours');
        $this->assertSame(7 * 86400, Links::linkLifetime(60 * 24 * 30), 'never longer than seven days');
        $this->assertSame(7 * 86400, Links::linkLifetime(0));
    }
}
