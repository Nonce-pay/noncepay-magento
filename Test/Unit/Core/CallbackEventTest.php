<?php

declare(strict_types=1);

namespace NoncePay\Payment\Test\Unit\Core;

use NoncePay\Payment\Core\Api;
use NoncePay\Payment\Core\Callback;
use NoncePay\Payment\Core\PublicKey;
use NoncePay\Payment\Test\Unit\Support\FakeShop;
use NoncePay\Payment\Test\Unit\Support\MemoryStore;
use PHPUnit\Framework\TestCase;

final class CallbackEventTest extends TestCase
{
    private const NOW = 1700000100;
    private const CHECKOUT = 'chk_2pX7mK9qL4nR1vT8wB5sY3';
    private const V1_LINK = '3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13';

    private MemoryStore $store;
    private FakeShop $shop;

    protected function setUp(): void
    {
        $this->store = new MemoryStore();
        $this->store->insertLink([
            'order_id' => 42,
            'link_id' => self::CHECKOUT,
            'payment_url' => 'https://checkout.noncepay.app/?id=00000000-0000-4000-8000-000000000001',
            'success_token' => 'secret',
            'amount' => '49.9',
            'currency' => 'USD',
            'tolerance' => '0.5',
            'expires_at' => 1800000000,
            'status' => 'open',
            'created_at' => 1700000000,
        ]);
        $this->shop = new FakeShop();
        $this->shop->orders[42] = ['state' => 'pending_payment', 'last_trans_id' => ''];
    }

    private function event(string $type = 'checkout.paid', array $data = [], string $id = 'evt_7tR2kM9pQ4xL1nV8wC5bZ3'): string
    {
        $data = str_starts_with($type, 'checkout.') ? array_merge([
            'object' => 'checkout',
            'id' => self::CHECKOUT,
            'type' => 'payment',
            'status' => 'paid',
            'amount' => '49.90',
            'currency' => 'usd',
            'amount_paid' => '49.90',
            'amount_due' => '0.00',
            'metadata' => ['order_id' => '000000042'],
        ], $data) : array_merge([
            'object' => 'payment',
            'id' => 'pay_8hQ2nV5kW1xC7mB3pL9rT4',
            'address_id' => 'addr_4vJ9kQ2mXnL8pR7sT1wY3z',
            'checkout_id' => self::CHECKOUT,
            'status' => substr($type, 8),
            'asset' => 'usdt',
            'network' => 'tron',
            'amount' => '49.97',
            'amount_forwarded' => null,
            'metadata' => [],
        ], $data);
        return (string) json_encode([
            'object' => 'event',
            'id' => $id,
            'type' => $type,
            'created_at' => '2023-11-14T22:15:00Z',
            'data' => $data,
        ]);
    }

    private static function header(string $body, int $t = self::NOW): string
    {
        return 't=' . $t . ',v1=' . PublicKeyTest::sign($t . '.' . $body);
    }

    private function handle(string $body, ?string $header = null): array
    {
        $api = new Api('https://api.test', fn () => [200, json_encode(['object' => 'public_key', 'pem' => PublicKeyTest::pem()])]);
        $callback = new Callback($this->store, $this->shop, new PublicKey($api, $this->store), self::NOW);
        return $callback->handleEvent($body, $header ?? self::header($body), ['order_id' => '42']);
    }

    public function testCheckoutPaidCapturesTheOrder(): void
    {
        $this->assertSame(200, $this->handle($this->event())[0]);
        $this->assertCount(1, $this->shop->captures);
        $this->assertSame(42, $this->shop->captures[0]['order_id']);
        $this->assertSame(self::CHECKOUT, $this->shop->captures[0]['link_id']);
        $this->assertSame('NoncePay: checkout ' . self::CHECKOUT . ' paid, 49.9 USD received.', $this->shop->captures[0]['note']);
        $this->assertSame(['paid', '49.9'], [$this->store->links[0]['status'], $this->store->links[0]['paid_amount']]);
        $this->assertSame('Success', $this->shop->lastLog());
    }

    public function testRefusesAMissingMalformedTamperedOrForeignSignature(): void
    {
        $body = $this->event();
        $tampered = str_replace('"amount_paid":"49.90"', '"amount_paid":"99.90"', $body);
        $reencoded = (string) json_encode(json_decode($body, true), JSON_PRETTY_PRINT);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_sign(self::NOW . '.' . $body, $foreign, $key, OPENSSL_ALGO_SHA256);

        foreach ([
            'missing' => [$body, ''],
            'malformed' => [$body, 'v1=' . PublicKeyTest::sign($body)],
            'tampered' => [$tampered, self::header($body)],
            'raw body' => [$reencoded, self::header($body)],
            'v1-style, without the timestamp' => [$body, 't=' . self::NOW . ',v1=' . PublicKeyTest::sign($body)],
            'foreign key' => [$body, 't=' . self::NOW . ',v1=' . base64_encode($foreign)],
        ] as $case => [$sent, $header]) {
            $this->assertSame([401, 'Bad signature'], $this->handle($sent, $header), $case);
        }
        $this->assertSame([], $this->shop->captures);
        $this->assertSame('open', $this->store->links[0]['status']);
        $this->assertTrue($this->shop->logs[0]['problem']);
        $this->assertSame('missing', $this->shop->logs[0]['context']['signature']);
    }

    public function testRefusesAnEventSignedMoreThanFiveMinutesAway(): void
    {
        $body = $this->event();
        $this->assertSame(401, $this->handle($body, self::header($body, self::NOW - 301))[0]);
        $this->assertSame(401, $this->handle($body, self::header($body, self::NOW + 301))[0]);
        $this->assertSame('stale', $this->shop->logs[0]['context']['signature']);
        $this->assertSame(200, $this->handle($body, self::header($body, self::NOW - 300))[0]);
    }

    public function testCapturesAReplayedOrResentEventOnce(): void
    {
        $body = $this->event();
        $this->handle($body);
        $this->assertSame(200, $this->handle($body)[0]);
        $this->assertSame(200, $this->handle($body, self::header($body, self::NOW - 60))[0]);
        $this->assertCount(1, $this->shop->captures);
        $this->assertSame('Duplicate, already handled', $this->shop->lastLog());
    }

    public function testPaymentEventsAreAcknowledgedWithoutCapturing(): void
    {
        $this->assertSame(200, $this->handle($this->event('payment.detected'))[0]);
        $this->assertSame('Event payment.detected', $this->shop->lastLog());
        $this->assertSame(200, $this->handle($this->event('payment.forwarded', ['amount_forwarded' => '49.04']))[0]);
        $this->assertSame(200, $this->handle($this->event('payment.below_minimum', ['amount' => '1']))[0]);
        $this->assertTrue($this->shop->logs[2]['problem']);
        $this->assertSame([], $this->shop->captures);
        $this->assertSame('open', $this->store->links[0]['status']);
    }

    public function testRefusesAnEventOfAnUnknownCheckout(): void
    {
        $this->assertSame([400, 'Unknown checkout'], $this->handle($this->event('payment.forwarded', ['checkout_id' => 'chk_unknown'])));
        $this->assertSame([400, 'Unknown checkout'], $this->handle($this->event('checkout.paid', ['id' => 'chk_unknown'])));
        $this->assertSame(400, $this->handle($this->event('payment.forwarded', ['checkout_id' => null]))[0]);
        $this->assertSame([], $this->shop->captures);
    }

    public function testAnEventCannotSettleAV1LinkOfTheSameShop(): void
    {
        $this->store->insertLink(array_merge($this->store->links[0], ['link_id' => self::V1_LINK, 'success_token' => 'v1']));
        $this->assertSame(400, $this->handle($this->event('checkout.paid', ['id' => self::V1_LINK]))[0]);
        $this->assertSame([], $this->shop->captures);
    }

    public function testCheckoutExpiredLeavesTheOrderPending(): void
    {
        $this->assertSame(200, $this->handle($this->event('checkout.expired', ['status' => 'expired', 'amount_paid' => '0.00']))[0]);
        $this->assertSame([], $this->shop->captures);
        $this->assertSame('pending_payment', $this->shop->orders[42]['state']);
        $this->assertSame('Event checkout.expired', $this->shop->lastLog());
    }

    public function testIgnoresAnUnknownEventTypeOrACheckoutNotPaid(): void
    {
        $this->assertSame(200, $this->handle($this->event('checkout.refunded'))[0]);
        $this->assertSame('Unknown event type, ignored', $this->shop->lastLog());
        $this->assertSame(200, $this->handle($this->event('checkout.paid', ['status' => 'open']))[0]);
        $this->assertSame([], $this->shop->captures);
    }

    public function testChecksTheSignedAmountAgainstTheStoredCheckout(): void
    {
        $this->handle($this->event('checkout.paid', ['amount' => '4.99', 'amount_paid' => '4.99']));
        $this->handle($this->event('checkout.paid', ['currency' => 'eur']));
        $this->handle($this->event('checkout.paid', ['amount_paid' => '49.65']));
        $this->assertSame([], $this->shop->captures);
        $this->assertCount(3, $this->shop->comments[42]);
        $this->assertStringContainsString('received 49.65 USD, short of 49.9 USD', $this->shop->comments[42][2]);
        $this->assertSame('open', $this->store->links[0]['status']);
    }

    public function testCapturesWithinTheToleranceAndRecordsAnOverpayment(): void
    {
        $this->handle($this->event('checkout.paid', ['amount_paid' => '49.66']));
        $this->assertStringEndsWith('Underpaid by 0.24 USD, within the 0.5% tolerance.', $this->shop->captures[0]['note']);

        $this->setUp();
        $this->handle($this->event('checkout.paid', ['amount_paid' => '60.12']));
        $this->assertStringEndsWith('Overpaid by 10.22 USD.', $this->shop->captures[0]['note']);
        $this->assertSame('60.12', $this->store->links[0]['paid_amount']);
    }

    public function testAsksForARetryWhenTheCaptureFails(): void
    {
        $this->shop->refuseCapture = true;
        $this->assertSame(503, $this->handle($this->event())[0]);
        $this->assertSame('open', $this->store->links[0]['status']);
        $this->shop->refuseCapture = false;
        $this->assertSame(200, $this->handle($this->event())[0]);
        $this->assertCount(1, $this->shop->captures);
    }
}
