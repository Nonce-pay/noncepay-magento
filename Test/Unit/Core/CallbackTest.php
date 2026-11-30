<?php

declare(strict_types=1);

namespace NoncePay\Payment\Test\Unit\Core;

use NoncePay\Payment\Core\Api;
use NoncePay\Payment\Core\Callback;
use NoncePay\Payment\Core\PublicKey;
use NoncePay\Payment\Test\Unit\Support\FakeShop;
use NoncePay\Payment\Test\Unit\Support\MemoryStore;
use PHPUnit\Framework\TestCase;

final class CallbackTest extends TestCase
{
    private const LINK = '3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13';

    private MemoryStore $store;
    private FakeShop $shop;

    protected function setUp(): void
    {
        $this->store = new MemoryStore();
        $this->store->insertLink([
            'order_id' => 42,
            'link_id' => self::LINK,
            'payment_url' => 'https://noncepay.app/pay/?id=' . self::LINK,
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

    private function paid(array $overrides = []): string
    {
        return (string) json_encode(array_merge([
            'type' => 'payment',
            'link_id' => self::LINK,
            'value' => '49.90',
            'currency' => 'USD',
            'paid_amount_fiat' => '49.90',
            'paid_coin' => 'trc20_usdt',
            'paid_amount' => '49.9',
            'exchange_rate' => '1',
            'txids' => 'abc123',
            'address_in' => 'TXyz',
            'is_paid' => '1',
        ], $overrides));
    }

    private function handle(string $body, ?string $signature = null, array $query = ['order_id' => '42']): array
    {
        $api = new Api('https://api.test', fn () => [200, json_encode(['object' => 'public_key', 'pem' => PublicKeyTest::pem()])]);
        $callback = new Callback($this->store, $this->shop, new PublicKey($api, $this->store), 1700000100);
        return $callback->handle($body, $signature ?? PublicKeyTest::sign($body), $query);
    }

    public function testCapturesTheOrderOfAPaidLink(): void
    {
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertCount(1, $this->shop->captures);
        $this->assertSame(42, $this->shop->captures[0]['order_id']);
        $this->assertSame(self::LINK, $this->shop->captures[0]['link_id']);
        $this->assertSame(
            'NoncePay: payment link ' . self::LINK . ' paid, 49.9 USD received in trc20_usdt (transactions abc123).',
            $this->shop->captures[0]['note']
        );
        $this->assertSame(['paid', '49.9'], [$this->store->links[0]['status'], $this->store->links[0]['paid_amount']]);
        $this->assertSame('Success', $this->shop->lastLog());
    }

    public function testRejectsABadSignatureSoNoncePayRetries(): void
    {
        $this->assertSame([401, 'Bad signature'], $this->handle($this->paid(), PublicKeyTest::sign('something else')));
        $this->assertSame([401, 'Bad signature'], $this->handle($this->paid(), ''));
        $this->assertSame([], $this->shop->captures);
        $this->assertSame('Invalid signature', $this->shop->lastLog());
        $this->assertTrue($this->shop->logs[0]['problem']);
    }

    public function testCapturesADuplicateCallbackOnce(): void
    {
        $this->handle($this->paid());
        $this->store->links[0]['status'] = 'open';
        $this->shop->orders[42]['state'] = 'pending_payment';
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertCount(1, $this->shop->captures);
        $this->assertSame('Duplicate, already captured', $this->shop->lastLog());
    }

    public function testTheOrderComesFromTheStoredLinkNotTheUnsignedUrl(): void
    {
        $this->shop->orders[99] = ['state' => 'pending_payment', 'last_trans_id' => ''];
        $this->handle($this->paid(), null, ['order_id' => '99']);
        $this->assertSame(42, $this->shop->captures[0]['order_id']);
    }

    public function testAcknowledgesDepositCallbacksWithoutCapturing(): void
    {
        $body = (string) json_encode(['uuid' => 'd1', 'coin' => 'trc20_usdt', 'value_coin' => '10', 'pending' => '0', 'txid_in' => 'abc']);
        $this->assertSame([200, '*ok*'], $this->handle($body, null, ['order_id' => '42', 'noncepay_link' => self::LINK]));
        $this->assertSame([], $this->shop->captures);
        $this->assertSame('Deposit notification', $this->shop->lastLog());
    }

    public function testIgnoresAnUnknownLink(): void
    {
        $this->assertSame([200, '*ok*'], $this->handle($this->paid(['link_id' => 'ffffffff-0000-4000-8000-000000000000'])));
        $this->assertSame([], $this->shop->captures);
    }

    public function testNotesAShortfallWithinTheTolerance(): void
    {
        $this->handle($this->paid(['paid_amount_fiat' => '49.66']));
        $this->assertCount(1, $this->shop->captures);
        $this->assertStringEndsWith('Underpaid by 0.24 USD, within the 0.5% tolerance.', $this->shop->captures[0]['note']);
    }

    public function testLeavesTheOrderPendingBelowTheTolerance(): void
    {
        $this->assertSame([200, '*ok*'], $this->handle($this->paid(['paid_amount_fiat' => '49.65'])));
        $this->assertSame([], $this->shop->captures);
        $this->assertSame('pending_payment', $this->shop->orders[42]['state']);
        $this->assertStringContainsString('received 49.65 USD, short of 49.9 USD', $this->shop->comments[42][0]);
        $this->assertSame('open', $this->store->links[0]['status']);
    }

    public function testCapturesNothingWhenTheSignedAmountIsNotTheStoredLink(): void
    {
        $this->handle($this->paid(['value' => '4.99', 'paid_amount_fiat' => '4.99']));
        $this->handle($this->paid(['currency' => 'EUR']));
        $this->assertSame([], $this->shop->captures);
        $this->assertCount(2, $this->shop->comments[42]);
        $this->assertSame('Amount mismatch, review manually', $this->shop->lastLog());
    }

    public function testRecordsAnOverpayment(): void
    {
        $this->handle($this->paid(['paid_amount_fiat' => '60.12']));
        $this->assertStringEndsWith('Overpaid by 10.22 USD.', $this->shop->captures[0]['note']);
        $this->assertSame('60.12', $this->store->links[0]['paid_amount']);
    }

    public function testLeavesAnOrderThatIsNoLongerPendingForReview(): void
    {
        $this->shop->orders[42]['state'] = 'canceled';
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertSame([], $this->shop->captures);
        $this->assertStringContainsString('but the order is canceled', $this->shop->comments[42][0]);
        $this->assertSame('paid', $this->store->links[0]['status']);
    }

    public function testAsksForARetryWhenBusyOrWhenTheCaptureFails(): void
    {
        $this->shop->lockFree = false;
        $this->assertSame(503, $this->handle($this->paid())[0]);
        $this->shop->lockFree = true;
        $this->shop->refuseCapture = true;
        $this->assertSame(503, $this->handle($this->paid())[0]);
        $this->assertSame('open', $this->store->links[0]['status']);
        $this->shop->refuseCapture = false;
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertCount(1, $this->shop->captures);
    }
}
