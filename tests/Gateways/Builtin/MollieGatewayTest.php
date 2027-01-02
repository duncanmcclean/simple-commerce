<?php

use DuncanMcClean\SimpleCommerce\Events\OrderPaymentFailed;
use DuncanMcClean\SimpleCommerce\Facades\Coupon;
use DuncanMcClean\SimpleCommerce\Facades\Order;
use DuncanMcClean\SimpleCommerce\Facades\Product;
use DuncanMcClean\SimpleCommerce\Gateways\Builtin\MollieGateway;
use DuncanMcClean\SimpleCommerce\Orders\OrderStatus;
use DuncanMcClean\SimpleCommerce\Orders\PaymentStatus;
use DuncanMcClean\SimpleCommerce\Tests\Helpers\Invader;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Mollie\Api\MollieApiClient;
use Statamic\Facades\Collection;

beforeEach(function (): void {
    $config = [
        'key' => env('MOLLIE_KEY'),
        'profile' => env('MOLLIE_PROFILE'),
    ];

    $this->gateway = new MollieGateway($config, 'mollie');

    Collection::make('products')->title('Products')->save();
    Collection::make('orders')->title('Order')->save();
});

test('has a name', function (): void {
    $name = $this->gateway->name();

    expect($name)->toBeString();
    expect($name)->toBe('Mollie');
});

test('can prepare', function (): void {
    $product = Product::make()
        ->price(5500)
        ->data(['title' => 'Concert Ticket']);

    $product->save();

    $order = Order::make()->lineItems([
        [
            'id' => app('stache')->generateId(),
            'product' => $product->id,
            'quantity' => 1,
            'total' => 5500,
            'metadata' => [],
        ],
    ])->grandTotal(5500)->merge([
        'title' => '#0001',
    ]);

    $order->save();

    $prepare = $this->gateway->prepare(
        new Request,
        $order
    );

    expect($prepare)->toBeArray();
    expect($prepare['id'])->toContain('tr_');

    $molliePayment = (new Invader($this->gateway))->mollie->payments->get($prepare['id']);

    expect($molliePayment->amount->value)->toBe('55.00');
    expect($molliePayment->description)->toBe('Order '.$order->orderNumber());
    expect($molliePayment->redirectUrl)->toContain('/!/simple-commerce/gateways/mollie/callback?_order_id='.$order->id());
})->skip('Mollie test account is not activated.');

test('can refund charge', function (): void {
    $this->markTestIncomplete('Need to figure out how we can fake a REAL payment, so we can then go onto refund it.');

    $order = Order::make();
    $order->save();

    $refund = $this->gateway->refund($order);

    expect($refund)->toBeArray();
})->skip(! env('MOLLIE_KEY'));

test('can hit webhook', function (): void {
    (new Invader($this->gateway))->setupMollie();

    $molliePayment = (new Invader($this->gateway))->mollie->payments->create([
        'amount' => [
            'currency' => 'GBP',
            'value' => '12.34',
        ],
        'description' => 'Order #12345689',
        'redirectUrl' => 'https://example.com/redirect',
        'webhookUrl' => 'https://example.com/webhook',
        'metadata' => [
            'order_id' => '12345689',
        ],
    ]);

    $payload = [
        'id' => $molliePayment->id,
    ];

    $webhook = $this->gateway->webhook(new Request([], $payload));

    expect(null)->toBe($webhook);
})->skip('Mollie test account is not activated.');

test('can hit webhook with paid payment', function (): void {
    $order = Order::make()->grandTotal(1234)->merge([
        'mollie' => ['id' => $molliePaymentId = 'tr_'.Str::random()],
    ]);

    $order->save();

    $gateway = fakeMollieGateway(['id' => $molliePaymentId, 'amount' => ['value' => '12.34', 'currency' => 'GBP']]);

    $gateway->webhook(new Request([], ['id' => $molliePaymentId]));

    expect(PaymentStatus::Paid)->toBe($order->fresh()->paymentStatus());
});

test('can hit webhook with paid payment after a newer payment was prepared for the order', function (): void {
    $order = Order::make()->grandTotal(1234)->merge([
        'mollie' => ['id' => 'tr_'.Str::random()],
    ]);

    $order->save();

    $gateway = fakeMollieGateway([
        'id' => $molliePaymentId = 'tr_'.Str::random(),
        'amount' => ['value' => '12.34', 'currency' => 'GBP'],
        'metadata' => ['order_id' => $order->id()],
    ]);

    $gateway->webhook(new Request([], ['id' => $molliePaymentId]));

    expect(PaymentStatus::Paid)->toBe($order->fresh()->paymentStatus());
});

test('cant hit webhook with failed or expired payment once the order has been paid or refunded', function (string $status, PaymentStatus $paymentStatus): void {
    Event::fake([OrderPaymentFailed::class]);

    $order = Order::make()->grandTotal(1234)->paymentStatus($paymentStatus)->merge([
        'mollie' => ['id' => $molliePaymentId = 'tr_'.Str::random()],
    ]);

    $order->gatewayData(gateway: 'mollie', data: ['id' => $paidMolliePaymentId = 'tr_'.Str::random()]);
    $order->save();

    $gateway = fakeMollieGateway([
        'id' => $molliePaymentId,
        'status' => $status,
        'amount' => ['value' => '12.34', 'currency' => 'GBP'],
        'metadata' => ['order_id' => $order->id()],
    ]);

    $gateway->webhook(new Request([], ['id' => $molliePaymentId]));

    expect($order->fresh()->gatewayData()->data()->get('id'))->toBe($paidMolliePaymentId);
    Event::assertNotDispatched(OrderPaymentFailed::class);
})->with(['failed', 'expired'])->with([PaymentStatus::Paid, PaymentStatus::Refunded]);

test('cant hit webhook with paid payment when amount paid does not match order', function (array $amount): void {
    $order = Order::make()->grandTotal(50000)->merge([
        'mollie' => ['id' => $molliePaymentId = 'tr_'.Str::random()],
    ]);

    $order->save();

    $gateway = fakeMollieGateway(['id' => $molliePaymentId, 'amount' => $amount]);

    $gateway->webhook(new Request([], ['id' => $molliePaymentId]));

    expect(PaymentStatus::Unpaid)->toBe($order->fresh()->paymentStatus());
})->with([
    'amount less than order total' => [['value' => '12.34', 'currency' => 'GBP']],
    'different currency' => [['value' => '500.00', 'currency' => 'EUR']],
]);

test('refunds the paid transaction when the coupon is no longer available', function (): void {
    $coupon = Coupon::make()
        ->code('MOLLIE-LIMIT')
        ->type('fixed')
        ->value(200)
        ->data(['redeemed' => 1, 'maximum_uses' => 1])
        ->save();

    $order = Order::make()
        ->coupon($coupon->id())
        ->couponTotal(200)
        ->grandTotal(800)
        ->save();

    $gateway = fakeMollieGateway([
        'id' => 'tr_original',
        'amount' => ['value' => '8.00', 'currency' => 'GBP'],
        'metadata' => ['order_id' => $order->id()],
    ], ['resource' => 'refund', 'id' => 're_123', 'status' => 'refunded']);

    $gateway->webhook(new Request([], ['id' => 'tr_original']));
    $gateway->webhook(new Request([], ['id' => 'tr_original']));

    expect($order->fresh()->status())->toBe(OrderStatus::Cancelled);
    expect($order->paymentStatus())->toBe(PaymentStatus::Refunded);
    expect($order->gatewayData()->refund()->get('id'))->toBe('re_123');
    expect($gateway->refundRequests)->toHaveCount(1);
    expect($gateway->refundRequests[0]['path'])->toBe('/v2/payments/tr_original/refunds');
    expect($gateway->refundRequests[0]['data']['amount'])->toBe(['currency' => 'GBP', 'value' => '8.00']);
});

function fakeMollieGateway(array $payment, array $refund = []): MollieGateway
{
    $payment = array_merge([
        'resource' => 'payment',
        'status' => 'paid',
    ], $payment);

    return new class($payment, $refund) extends MollieGateway
    {
        public array $refundRequests = [];

        public function __construct(private array $payment, private array $refund)
        {
            parent::__construct([], 'mollie');
        }

        protected function setupMollie()
        {
            $handler = HandlerStack::create(new MockHandler([
                new GuzzleResponse(200, [], json_encode($this->payment)),
                new GuzzleResponse(201, [], json_encode($this->refund)),
            ]));
            $handler->push(Middleware::mapRequest(function ($request) {
                if ($request->getMethod() === 'POST') {
                    $this->refundRequests[] = ['path' => $request->getUri()->getPath(), 'data' => json_decode((string) $request->getBody(), true)];
                }

                return $request;
            }));

            $this->mollie = new MollieApiClient(new GuzzleClient([
                'handler' => $handler,
            ]));

            $this->mollie->setApiKey('test_dHar4XY7LxsDOtmnkVtjNVWXLSlXsM');
        }
    };
}
