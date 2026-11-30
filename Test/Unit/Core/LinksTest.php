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
            'increment_id' => '000000042',
            'total' => '49.9000',
            'currency' => 'USD',
            'description' => 'Order #000000042',
            'callback_url' => 'https://shop.acme.test/noncepay/payment/callback/?order_id=42',
            'return_url' => 'https://shop.acme.test/noncepay/payment/return/',
            'pending_lifetime' => 480,
        ], $overrides);
    }

    public function testCreatesACheckoutForTheOrder(): void
    {
        $url = $this->links()->paymentUrl($this->order());

        $this->assertSame('https://checkout.noncepay.app/?id=00000000-0000-4000-8000-000000000001', $url);
        $this->assertSame('https://api.test/v2/checkouts', $this->fake->calls[0]);
        $this->assertSame([
            'type' => 'payment',
            'amount' => '49.9',
            'currency' => 'usd',
            'wallets' => [
                'evm' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266',
                'tron' => 'TJzXZQhbhJB3dA2TmxmvyPxk2nKsmZ6yWf',
            ],
            'assets' => [['asset' => 'usdt', 'network' => 'tron'], ['asset' => 'usdt', 'network' => 'bsc']],
            'webhook_url' => 'https://shop.acme.test/noncepay/payment/callback/?order_id=42',
            'notify_detected' => false,
            'redirect_url' => 'https://shop.acme.test/noncepay/payment/return/',
            'description' => 'Order #000000042',
            'merchant_name' => 'Acme <Store>',
            'logo_url' => 'https://acme.test/logo.png',
            'expires_at' => '2023-11-15T05:13:20Z',
            'tolerance_percent' => '0.5',
            'metadata' => ['order_id' => '000000042'],
        ], $this->fake->body(0));
        $this->assertSame(self::NOW + 7 * 3600, strtotime('2023-11-15T05:13:20Z'));

        $row = $this->store->links[0];
        $this->assertSame([42, 'chk_0000000000000000000001', 'token-1', '49.9', 'USD', '0.5', 'open'], [
            $row['order_id'], $row['link_id'], $row['success_token'], $row['amount'], $row['currency'],
            $row['tolerance'], $row['status'],
        ]);
    }

    public function testSendsASplitWalletAsSharesAndEveryCoinWhenNoneIsChosen(): void
    {
        $this->links([
            'address_evm' => '0.7@0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266|0.3@0x70997970C51812dc3A010C7d01b50e0d17dc79C8',
            'coins' => '',
        ])->paymentUrl($this->order());
        $body = $this->fake->body(0);
        $this->assertSame([
            ['address' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266', 'share' => '0.7'],
            ['address' => '0x70997970C51812dc3A010C7d01b50e0d17dc79C8', 'share' => '0.3'],
        ], $body['wallets']['evm']);
        $this->assertArrayNotHasKey('assets', $body);
    }

    public function testMapsTheStoredV1TickersToV2Assets(): void
    {
        $this->links(['coins' => 'eth,avax-c/usdc.e,trx,sol/sol,bch'])->paymentUrl($this->order());
        $this->assertSame([
            ['asset' => 'eth', 'network' => 'ethereum'],
            ['asset' => 'usdc.e', 'network' => 'avalanche'],
            ['asset' => 'trx', 'network' => 'tron'],
            ['asset' => 'sol', 'network' => 'solana'],
            ['asset' => 'bch', 'network' => 'bitcoincash'],
        ], $this->fake->body(0)['assets']);
    }

    public function testNeverLogsTheSuccessToken(): void
    {
        $this->links()->paymentUrl($this->order());
        $this->assertSame('[redacted]', $this->fake->logged[0]['success_token']);
    }

    public function testOmitsAZeroTolerance(): void
    {
        $this->links(['tolerance' => '0'])->paymentUrl($this->order());
        $this->assertArrayNotHasKey('tolerance_percent', $this->fake->body(0));
    }

    public function testReusesTheOpenLinkOnReload(): void
    {
        $first = $this->links()->paymentUrl($this->order());
        $second = $this->links([], self::NOW + 1800)->paymentUrl($this->order());
        $this->assertSame($first, $second);
        $this->assertSame(1, $this->fake->count('/v2/checkouts'));
        $this->assertSame('https://api.test/v2/checkouts/chk_0000000000000000000001', $this->fake->calls[1]);
    }

    public function testReusesTheOpenV1LinkOfAnOrderPlacedBeforeTheUpdate(): void
    {
        $this->store->insertLink([
            'order_id' => 42, 'link_id' => '3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13',
            'payment_url' => 'https://noncepay.app/pay/?id=3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13',
            'success_token' => 'v1-secret', 'amount' => '49.9', 'currency' => 'USD', 'tolerance' => '0.5',
            'expires_at' => self::NOW + 86400, 'status' => 'open', 'created_at' => self::NOW - 3600,
        ]);
        $url = $this->links()->paymentUrl($this->order());
        $this->assertSame('https://noncepay.app/pay/?id=3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13', $url);
        $this->assertSame(['https://api.test/link/3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13/'], $this->fake->calls);
    }

    public function testCreatesANewLinkWhenTheOldOneIsAboutToExpireOrWasDisabled(): void
    {
        $this->links()->paymentUrl($this->order());
        $this->links([], self::NOW + 7 * 3600 - 1800)->paymentUrl($this->order());
        $this->assertSame(2, $this->fake->count('/v2/checkouts'));

        $this->fake->responses['/v2/checkouts/chk_'] = [200, json_encode(['object' => 'checkout', 'status' => 'disabled'])];
        $this->links([], self::NOW + 7 * 3600 - 1800)->paymentUrl($this->order());
        $this->assertSame(3, $this->fake->count('/v2/checkouts'));
    }

    public function testKeepsTheStoredLinkWhenItsStatusCannotBeRead(): void
    {
        $first = $this->links()->paymentUrl($this->order());
        $this->fake->responses['/v2/checkouts/chk_'] = [0, 'timeout'];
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
        $this->fake->responses['/v2/checkouts'] = [400, json_encode(['error' => [
            'code' => 'invalid_destination', 'message' => 'Invalid tron address', 'param' => 'wallets.tron',
        ]])];
        try {
            $this->links()->paymentUrl($this->order());
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertStringContainsString('invalid_destination: Invalid tron address (wallets.tron)', $e->getMessage());
        }
        $this->assertSame([], $this->store->links);
    }

    public function testFindsTheReturningLinkByItsToken(): void
    {
        $this->links()->paymentUrl($this->order());
        $this->assertSame('chk_0000000000000000000001', $this->links()->returningLink('token-1')['link_id']);
        $this->assertNull($this->links()->returningLink('forged'));
        $this->assertNull($this->links()->returningLink(''));
    }

    public function testTheLinkEndsAnHourBeforeMagentoCancelsThePendingOrder(): void
    {
        $this->assertSame(7 * 3600, Links::linkLifetime(480));
        $this->assertSame(2 * 3600, Links::linkLifetime(60), 'never shorter than two hours');
        $this->assertSame(7 * 86400, Links::linkLifetime(60 * 24 * 30), 'never longer than seven days');
        $this->assertSame(7 * 86400, Links::linkLifetime(0));
    }
}
