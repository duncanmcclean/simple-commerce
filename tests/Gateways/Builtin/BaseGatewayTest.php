<?php

use DuncanMcClean\SimpleCommerce\Events\PaymentStatusUpdated;
use DuncanMcClean\SimpleCommerce\Events\PostCheckout;
use DuncanMcClean\SimpleCommerce\Facades\Coupon;
use DuncanMcClean\SimpleCommerce\Facades\Order;
use DuncanMcClean\SimpleCommerce\Facades\Product;
use DuncanMcClean\SimpleCommerce\Orders\OrderStatus;
use DuncanMcClean\SimpleCommerce\Orders\PaymentStatus;
use DuncanMcClean\SimpleCommerce\Tests\Fixtures\Gateways\FakeOffsiteGateway;
use DuncanMcClean\SimpleCommerce\Tests\Fixtures\Gateways\FakeOnsiteGateway;
use DuncanMcClean\SimpleCommerce\Tests\Helpers\SetupCollections;
use Illuminate\Support\Facades\Event;

uses(SetupCollections::class);

beforeEach(function (): void {
    $this->setupCollections();
});

test('can mark order as paid with offsite gateway', function (): void {
    Event::fake();

    $fakeGateway = new FakeOffsiteGateway;

    $product = Product::make()
        ->price(1500)
        ->stock(10)
        ->data([
            'title' => 'Smth',
        ]);

    $product->save();

    $order = Order::make()
        ->lineItems([
            [
                'product' => $product->id(),
                'quantity' => 1,
                'total' => 1500,
            ],
        ]);

    $order->save();

    $markOrderAsPaid = $fakeGateway->markOrderAsPaid($order);

    // Assert order has been marked as paid
    expect($markOrderAsPaid)->toBeTrue();
    expect(PaymentStatus::Paid)->toBe($order->fresh()->paymentStatus());

    Event::assertDispatched(PaymentStatusUpdated::class);

    // Assert stock count has been updated
    expect(9)->toBe($product->fresh()->stock());
});

test('can mark order as paid with offsite gateway and ensure gateway is set in order paid event', function (): void {
    Event::fake();

    $fakeGateway = new FakeOffsiteGateway;

    $product = Product::make()
        ->price(1500)
        ->stock(10)
        ->data([
            'title' => 'Smth',
        ]);

    $product->save();

    $order = Order::make()
        ->lineItems([
            [
                'product' => $product->id(),
                'quantity' => 1,
                'total' => 1500,
            ],
        ]);

    $order->save();

    $markOrderAsPaid = $fakeGateway->markOrderAsPaid($order);

    // Assert order has been marked as paid
    expect($markOrderAsPaid)->toBeTrue();
    expect(PaymentStatus::Paid)->toBe($order->fresh()->paymentStatus());

    Event::assertDispatched(function (PaymentStatusUpdated $event) {
        return $event->order->gateway['use'] === FakeOffsiteGateway::handle();
    });

    // Assert stock count has been updated
    expect(9)->toBe($product->fresh()->stock());
});

test('can mark order as paid with onsite gateway', function (): void {
    Event::fake();

    $fakeGateway = new FakeOnsiteGateway;

    $product = Product::make()
        ->price(1500)
        ->data([
            'title' => 'Smth',
        ]);

    $product->save();

    $order = Order::make()
        ->lineItems([
            [
                'product' => $product->id(),
                'quantity' => 1,
                'total' => 1500,
            ],
        ]);

    $order->save();

    $markOrderAsPaid = $fakeGateway->markOrderAsPaid($order);

    // Assert order has been marked as paid
    expect($markOrderAsPaid)->toBeTrue();
    expect(PaymentStatus::Paid)->toBe($order->fresh()->paymentStatus());

    Event::assertDispatched(PaymentStatusUpdated::class);
});

test('can mark order as paid with onsite gateway and ensure gateway is set in order paid event', function (): void {
    Event::fake();

    $fakeGateway = new FakeOnsiteGateway;

    $product = Product::make()
        ->price(1500)
        ->data([
            'title' => 'Smth',
        ]);

    $product->save();

    $order = Order::make()
        ->lineItems([
            [
                'product' => $product->id(),
                'quantity' => 1,
                'total' => 1500,
            ],
        ]);

    $order->save();

    $markOrderAsPaid = $fakeGateway->markOrderAsPaid($order);

    // Assert order has been marked as paid
    expect($markOrderAsPaid)->toBeTrue();
    expect(PaymentStatus::Paid)->toBe($order->fresh()->paymentStatus());

    Event::assertDispatched(function (PaymentStatusUpdated $event) {
        return $event->order->gateway['use'] === FakeOnsiteGateway::handle();
    });
});

test('preserves custom gateway payment data while refreshing the order', function (bool $exhausted): void {
    Event::fake();

    $coupon = Coupon::make()
        ->code('CUSTOM')
        ->type('fixed')
        ->value(200)
        ->data(['redeemed' => (int) $exhausted, 'maximum_uses' => 1])
        ->save();

    $order = Order::make()
        ->coupon($coupon->id())
        ->grandTotal(800)
        ->save();

    $staleOrder = clone $order;
    $staleOrder->gatewayData(data: ['id' => 'confirmed-payment']);
    $order->grandTotal(1000)->save();

    $gateway = new class extends FakeOffsiteGateway
    {
        public ?string $refundedPayment = null;

        public function markOrderAsPaid(DuncanMcClean\SimpleCommerce\Contracts\Order $order, array $data = []): bool
        {
            return parent::markOrderAsPaid($order, $data);
        }

        public function refund(DuncanMcClean\SimpleCommerce\Contracts\Order $order): ?array
        {
            $this->refundedPayment = $order->gatewayData()->data()->get('id');

            return ['id' => 'refund-123', 'status' => 'succeeded'];
        }
    };

    expect($gateway->markOrderAsPaid($staleOrder))->toBe(! $exhausted);
    expect($order->fresh()->grandTotal())->toBe(1000);
    expect($order->gatewayData()->data()->get('id'))->toBe('confirmed-payment');
    expect($order->paymentStatus())->toBe($exhausted ? PaymentStatus::Refunded : PaymentStatus::Paid);
    expect($gateway->refundedPayment)->toBe($exhausted ? 'confirmed-payment' : null);

    $staleOrder
        ->paymentStatus(PaymentStatus::Unpaid)
        ->status(OrderStatus::Cart);
    $staleOrder->gatewayData(data: ['id' => 'stale-payment']);

    expect($gateway->markOrderAsPaid($staleOrder))->toBe(! $exhausted);
    expect($order->fresh()->gatewayData()->data()->get('id'))->toBe('confirmed-payment');
    expect($order->status())->toBe($exhausted ? OrderStatus::Cancelled : OrderStatus::Placed);
})->with(['available coupon' => false, 'exhausted coupon' => true]);

test('only completes the available coupon uses and refunds other payments once', function (): void {
    Event::fake();

    $coupon = Coupon::make()
        ->code('LIMITED')
        ->type('fixed')
        ->value(200)
        ->data(['redeemed' => 0, 'maximum_uses' => 1])
        ->save();

    $product = Product::make()
        ->price(1000)
        ->stock(10)
        ->data(['title' => 'Product'])
        ->save();

    $orders = collect(range(1, 3))
        ->map(fn () => Order::make()
            ->coupon($coupon->id())
            ->couponTotal(200)
            ->grandTotal(800)
            ->lineItems([
                ['product' => $product->id(), 'quantity' => 1, 'total' => 1000],
            ])
            ->save());

    $gateway = new class extends FakeOffsiteGateway
    {
        public array $refunds = [];

        public function refund(DuncanMcClean\SimpleCommerce\Contracts\Order $order): ?array
        {
            $this->refunds[] = $order->id();

            return ['id' => 'refund-'.$order->id(), 'status' => 'succeeded'];
        }
    };

    foreach ($orders as $index => $order) {
        $staleOrder = clone $order;

        expect($gateway->markOrderAsPaid($order))->toBe($index === 0);
        expect($gateway->markOrderAsPaid($staleOrder))->toBe($index === 0);
        expect($order->fresh()->status())->toBe($index === 0 ? OrderStatus::Placed : OrderStatus::Cancelled);
        expect($order->paymentStatus())->toBe($index === 0 ? PaymentStatus::Paid : PaymentStatus::Refunded);
        expect($order->grandTotal())->toBe(800);
    }

    expect($coupon->fresh()->get('redeemed'))->toBe(1);
    expect($product->fresh()->stock())->toBe(9);
    expect($gateway->refunds)->toBe($orders->skip(1)->map->id()->values()->all());
    Event::assertDispatchedTimes(PostCheckout::class, 1);
    Event::assertDispatched(PaymentStatusUpdated::class, fn ($event) => $event->paymentStatus === PaymentStatus::Paid && $event->order->id() === $orders->first()->id());
    Event::assertNotDispatched(PaymentStatusUpdated::class, fn ($event) => $event->paymentStatus === PaymentStatus::Paid && $event->order->id() !== $orders->first()->id());
});

test('keeps unconfirmed refunds cancelled and records a warning without retrying the payment', function (string $result): void {
    Event::fake();

    $coupon = Coupon::make()
        ->code('USED')
        ->type('fixed')
        ->value(200)
        ->data(['redeemed' => 1, 'maximum_uses' => 1])
        ->save();

    $order = Order::make()
        ->coupon($coupon->id())
        ->couponTotal(200)
        ->grandTotal(800)
        ->save();

    $gateway = new class($result) extends FakeOffsiteGateway
    {
        public int $refundCount = 0;

        public function __construct(private string $result)
        {
            parent::__construct();
        }

        public function refund(DuncanMcClean\SimpleCommerce\Contracts\Order $order): ?array
        {
            $this->refundCount++;

            if ($this->result === 'timeout') {
                throw new RuntimeException('Provider timed out');
            }

            return ['id' => 'refund-123', 'status' => $this->result];
        }
    };

    expect($gateway->markOrderAsPaid($order))->toBeFalse();
    expect($gateway->markOrderAsPaid($order))->toBeFalse();
    expect($order->fresh()->status())->toBe(OrderStatus::Cancelled);
    expect($order->paymentStatus())->toBe(PaymentStatus::Paid);
    expect($gateway->refundCount)->toBe(1);
    expect($order->statusLog()->last()->data['reason'])->toContain('refund');
    Event::assertNotDispatched(PostCheckout::class);
    Event::assertNotDispatched(PaymentStatusUpdated::class);
})->with(['pending', 'failed', 'timeout']);
