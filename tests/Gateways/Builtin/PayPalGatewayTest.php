<?php

use DuncanMcClean\SimpleCommerce\Exceptions\RefundFailed;
use DuncanMcClean\SimpleCommerce\Facades\Coupon;
use DuncanMcClean\SimpleCommerce\Facades\Order;
use DuncanMcClean\SimpleCommerce\Gateways\Builtin\PayPalGateway;
use DuncanMcClean\SimpleCommerce\Gateways\Manager;
use DuncanMcClean\SimpleCommerce\Orders\OrderStatus;
use DuncanMcClean\SimpleCommerce\Orders\PaymentStatus;
use DuncanMcClean\SimpleCommerce\Tests\Helpers\RefreshContent;
use DuncanMcClean\SimpleCommerce\Tests\Helpers\SetupCollections;
use Illuminate\Http\Request;
use PayPalCheckoutSdk\Payments\CapturesRefundRequest;

uses(SetupCollections::class);
uses(RefreshContent::class);

beforeEach(function (): void {
    $this->setupCollections();
});

test('can hit webhook with approved order', function (): void {
    $order = Order::make()->grandTotal(1234);
    $order->save();

    $gateway = fakePayPalGateway(paypalCapture($order->id(), '12.34'));

    $gateway->webhook(paypalWebhookRequest('PAYPAL_ORDER_123', $order->id()));

    expect($gateway->capturedOrderIds)->toBe(['PAYPAL_ORDER_123']);
    expect(PaymentStatus::Paid)->toBe($order->fresh()->paymentStatus());
});

test('can hit webhook with approved order and ignores the order id in the posted payload', function (): void {
    $cheapOrder = Order::make()->grandTotal(1);
    $cheapOrder->save();

    $expensiveOrder = Order::make()->grandTotal(50000);
    $expensiveOrder->save();

    $gateway = fakePayPalGateway(paypalCapture($cheapOrder->id(), '0.01'));

    $gateway->webhook(paypalWebhookRequest('PAYPAL_ORDER_123', $expensiveOrder->id()));

    expect(PaymentStatus::Unpaid)->toBe($expensiveOrder->fresh()->paymentStatus());
    expect(PaymentStatus::Paid)->toBe($cheapOrder->fresh()->paymentStatus());
});

test('cant hit webhook with approved order when capture does not match order', function (string $status, string $amount, string $currency, string $captureStatus): void {
    $order = Order::make()->grandTotal(50000);
    $order->save();

    $gateway = fakePayPalGateway(paypalCapture($order->id(), $amount, $currency, $status, $captureStatus));

    $gateway->webhook(paypalWebhookRequest('PAYPAL_ORDER_123', $order->id()));

    expect(PaymentStatus::Unpaid)->toBe($order->fresh()->paymentStatus());
})->with([
    'order not completed' => ['PENDING', '500.00', 'GBP', 'COMPLETED'],
    'capture pending' => ['COMPLETED', '500.00', 'GBP', 'PENDING'],
    'capture declined' => ['COMPLETED', '500.00', 'GBP', 'DECLINED'],
    'amount less than order total' => ['COMPLETED', '0.01', 'GBP', 'COMPLETED'],
    'different currency' => ['COMPLETED', '500.00', 'USD', 'COMPLETED'],
]);

function paypalWebhookRequest(string $paypalOrderId, string $customId): Request
{
    return new Request([], [], [], [], [], [], json_encode([
        'event_type' => 'CHECKOUT.ORDER.APPROVED',
        'resource' => [
            'id' => $paypalOrderId,
            'purchase_units' => [['custom_id' => $customId]],
        ],
    ]));
}

function paypalCapture(string $orderId, string $amount, string $currency = 'GBP', string $status = 'COMPLETED', string $captureStatus = 'COMPLETED'): array
{
    return [
        'id' => 'PAYPAL_ORDER_123',
        'status' => $status,
        'payer' => [
            'name' => ['given_name' => 'Duncan', 'surname' => 'McClean'],
            'email_address' => 'duncan@example.com',
        ],
        'purchase_units' => [
            [
                'custom_id' => $orderId,
                'payments' => [
                    'captures' => [
                        [
                            'id' => 'CAPTURE_123',
                            'status' => $captureStatus,
                            'amount' => ['value' => $amount, 'currency_code' => $currency],
                        ],
                    ],
                ],
            ],
        ],
    ];
}

test('refunds the captured payment when the coupon is no longer available', function (): void {
    $coupon = Coupon::make()
        ->code('PAYPAL-LIMIT')
        ->type('fixed')
        ->value(200)
        ->data(['redeemed' => 1, 'maximum_uses' => 1])
        ->save();

    $order = Order::make()
        ->coupon($coupon->id())
        ->couponTotal(200)
        ->grandTotal(800)
        ->save();

    $gateway = fakePayPalGateway(paypalCapture($order->id(), '8.00'), ['id' => 'REFUND_123', 'status' => 'COMPLETED']);

    $gateway->webhook(paypalWebhookRequest('PAYPAL_ORDER_123', $order->id()));
    $gateway->webhook(paypalWebhookRequest('PAYPAL_ORDER_123', $order->id()));

    expect($order->fresh()->status())->toBe(OrderStatus::Cancelled);
    expect($order->paymentStatus())->toBe(PaymentStatus::Refunded);
    expect($order->gatewayData()->refund()->get('id'))->toBe('REFUND_123');
    expect($gateway->refundedCaptureIds)->toBe(['CAPTURE_123']);
    expect($coupon->fresh()->get('redeemed'))->toBe(1);
});

test('does not mark a pending refund as completed', function (): void {
    $order = Order::make()
        ->grandTotal(800)
        ->paymentStatus(PaymentStatus::Paid)
        ->save();

    $capture = paypalCapture($order->id(), '8.00');
    $order->gatewayData(gateway: 'paypal', data: $capture);
    $order->save();

    $gateway = fakePayPalGateway($capture, ['id' => 'REFUND_123', 'status' => 'PENDING']);
    $manager = new class($gateway) extends Manager
    {
        public function __construct(private PayPalGateway $gateway) {}

        public function resolve(): PayPalGateway
        {
            return $this->gateway;
        }
    };

    expect(fn () => $manager->refund($order))
        ->toThrow(RefundFailed::class);

    expect($order->fresh()->paymentStatus())->toBe(PaymentStatus::Paid);
    expect($order->gatewayData()->refund()->get('status'))->toBe('PENDING');
});

function fakePayPalGateway(array $capture, array $refund = []): PayPalGateway
{
    return new class($capture, $refund) extends PayPalGateway
    {
        public array $capturedOrderIds = [];

        public array $refundedCaptureIds = [];

        public function __construct(private array $capture, private array $refund)
        {
            parent::__construct([], 'paypal');
        }

        protected function setupPayPal()
        {
            $this->paypalClient = new class($this->capture, $this->refund, $this->capturedOrderIds, $this->refundedCaptureIds)
            {
                public function __construct(private array $capture, private array $refund, private array &$capturedOrderIds, private array &$refundedCaptureIds) {}

                public function execute($request)
                {
                    if ($request instanceof CapturesRefundRequest) {
                        $this->refundedCaptureIds[] = explode('/', $request->path)[4];

                        return (object) ['result' => json_decode(json_encode($this->refund))];
                    }

                    $this->capturedOrderIds[] = explode('/', $request->path)[4];

                    return (object) ['result' => json_decode(json_encode($this->capture))];
                }
            };
        }
    };
}
