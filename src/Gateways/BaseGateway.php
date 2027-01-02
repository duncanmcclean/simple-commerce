<?php

namespace DuncanMcClean\SimpleCommerce\Gateways;

use DuncanMcClean\SimpleCommerce\Contracts\Order;
use DuncanMcClean\SimpleCommerce\Events\PostCheckout;
use DuncanMcClean\SimpleCommerce\Exceptions\CouponMaximumUsesReached;
use DuncanMcClean\SimpleCommerce\Exceptions\GatewayHasNotImplementedMethod;
use DuncanMcClean\SimpleCommerce\Orders\Checkout\CheckoutPipeline;
use DuncanMcClean\SimpleCommerce\Orders\Checkout\RedeemCoupon;
use DuncanMcClean\SimpleCommerce\Orders\OrderStatus;
use DuncanMcClean\SimpleCommerce\Orders\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Statamic\Extend\HasHandle;
use Throwable;

abstract class BaseGateway
{
    use HasHandle;

    private array $payments = [];

    public function __construct(
        protected array $config = [],
        protected string $redirectUrl = '/',
        protected string $errorRedirectUrl = '/'
    ) {}

    public function name(): string
    {
        return Str::title(class_basename($this));
    }

    public function displayName()
    {
        if ($displayName = $this->config()->get('display')) {
            return $displayName;
        }

        return $this->name();
    }

    public function config(): Collection
    {
        return collect($this->config);
    }

    public function setConfig(array $config)
    {
        $this->config = $config;

        return $this;
    }

    public function isOffsiteGateway(): bool
    {
        return false;
    }

    abstract public function prepare(Request $request, Order $order): array;

    public function checkout(Request $request, Order $order): array
    {
        throw new GatewayHasNotImplementedMethod('checkout');
    }

    public function checkoutRules(): array
    {
        return [];
    }

    public function checkoutMessages(): array
    {
        return [];
    }

    abstract public function refund(Order $order): ?array;

    public function callback(Request $request): bool
    {
        throw new GatewayHasNotImplementedMethod('callback');
    }

    public function webhook(Request $request)
    {
        throw new GatewayHasNotImplementedMethod('webhook');
    }

    public function fieldtypeDisplay($value): array
    {
        return [
            'text' => isset($value['data']) ? $value['data']['id'] : $value['id'],
            'url' => null,
        ];
    }

    public function callbackUrl(array $extraParamters = []): string
    {
        $data = array_merge($extraParamters, [
            'gateway' => static::handle(),
            '_redirect' => $this->redirectUrl,
            '_error_redirect' => $this->errorRedirectUrl,
        ]);

        return route('statamic.simple-commerce.gateways.callback', $data);
    }

    public function webhookUrl(): ?string
    {
        if (app()->environment('testing')) {
            return null;
        }

        return Str::finish(config('app.url'), '/').config('statamic.routes.action').'/simple-commerce/gateways/'.$this::handle().'/webhook';
    }

    public function redirectUrl(): ?string
    {
        return $this->redirectUrl;
    }

    public function errorRedirectUrl(): ?string
    {
        return $this->errorRedirectUrl;
    }

    /**
     * Once you've confirmed that the payment has been made, you can mark the order as paid
     * using this method. For off-site gateways, it'll handle updating stock & redeeming any coupons.
     */
    public function markOrderAsPaid(Order $order, array $data = []): bool
    {
        if (! $order->resource()) {
            $order->save();
        }

        $payment = $this->payments[$order->id()] ?? [];
        $gatewayData = $order->gatewayData()?->data()?->all();

        return Cache::lock("simple-commerce:order:{$order->id()}", 120)
            ->block(15, function () use ($order, $data, $payment, $gatewayData) {
                $order->fresh();

                if ($order->paymentStatus() !== PaymentStatus::Unpaid) {
                    return $order->paymentStatus() === PaymentStatus::Paid && $order->status() !== OrderStatus::Cancelled;
                }

                if ($payment && ! $this->updateOrderFromPayment($order, $payment)) {
                    return false;
                }

                if (! $payment) {
                    $order->gatewayData(data: $gatewayData);
                }

                $order->gatewayData(gateway: static::handle());
                $order->save();

                try {
                    app(RedeemCoupon::class)->handle($order, fn ($order) => $order);
                } catch (CouponMaximumUsesReached $e) {
                    $this->cancelAndRefund($order, $e->getMessage());

                    return false;
                }

                if ($this->isOffsiteGateway()) {
                    $order = app(CheckoutPipeline::class)
                        ->send($order)
                        ->thenReturn();

                    $order->updateOrderStatus(OrderStatus::Placed);
                    $order->updatePaymentStatus(PaymentStatus::Paid, $data);

                    event(new PostCheckout($order, request()));

                    return true;
                }

                $order->updatePaymentStatus(PaymentStatus::Paid, $data);

                return true;
            });
    }

    protected function updateOrderFromPayment(Order $order, array $payment): bool
    {
        $order->gatewayData(data: $payment);

        return true;
    }

    protected function completePayment(Order $order, array $payment): bool
    {
        $orderId = $order->id();
        $previousPayment = $this->payments[$orderId] ?? null;
        $this->payments[$orderId] = $payment;

        try {
            return $this->markOrderAsPaid($order);
        } finally {
            if ($previousPayment === null) {
                unset($this->payments[$orderId]);
            } else {
                $this->payments[$orderId] = $previousPayment;
            }
        }
    }

    private function cancelAndRefund(Order $order, string $reason): void
    {
        $order->gatewayData(refund: ['status' => 'unknown']);
        $order
            ->status(OrderStatus::Cancelled)
            ->paymentStatus(PaymentStatus::Paid)
            ->appendToStatusLog(PaymentStatus::Paid)
            ->appendToStatusLog(OrderStatus::Cancelled, ['reason' => $reason.' '.__('Check the payment gateway to confirm the refund.')])
            ->save();

        try {
            $refund = $this->refund($order) ?? [];
            $order->gatewayData(refund: $refund);
            $order->save();

            if (in_array(strtolower($refund['status'] ?? ''), ['succeeded', 'completed', 'refunded'])) {
                $order->refund($refund);

                return;
            }

            $reason = __('The automatic refund has not been confirmed. Check the payment gateway before attempting another refund.');
        } catch (Throwable $e) {
            report($e);

            $reason = __('The automatic refund could not be confirmed. Check the payment gateway before attempting another refund.');
        }

        $order
            ->appendToStatusLog(OrderStatus::Cancelled, ['reason' => $reason])
            ->save();

        Log::warning($reason, ['order_id' => $order->id(), 'gateway' => static::handle()]);
    }
}
