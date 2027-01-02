<?php

namespace DuncanMcClean\SimpleCommerce\Http\Controllers;

use DuncanMcClean\SimpleCommerce\Exceptions\GatewayCallbackMethodDoesNotExist;
use DuncanMcClean\SimpleCommerce\Exceptions\GatewayDoesNotExist;
use DuncanMcClean\SimpleCommerce\Facades\Gateway;
use DuncanMcClean\SimpleCommerce\Facades\Order;
use DuncanMcClean\SimpleCommerce\Orders\Cart\Drivers\CartDriver;
use DuncanMcClean\SimpleCommerce\Orders\OrderStatus;
use DuncanMcClean\SimpleCommerce\Orders\PaymentStatus;
use DuncanMcClean\SimpleCommerce\SimpleCommerce;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class GatewayCallbackController extends BaseActionController
{
    use CartDriver;

    public function index(Request $request, $gateway)
    {
        if ($request->has('_order_id')) {
            abort_unless($this->hasCart() && $this->getCartKey() === $request->get('_order_id'), 403);
        }

        $order = $request->has('_order_id')
            ? Order::find($request->get('_order_id'))
            : $this->getCart();

        $gatewayName = $gateway;

        $gateway = SimpleCommerce::gateways()
            ->where('handle', $gateway)
            ->first();

        if (! $gateway) {
            throw new GatewayDoesNotExist("Gateway [{$gatewayName}] does not exist.");
        }

        try {
            $callbackSuccess = Gateway::use($gateway['handle'])->callback($request);
        } catch (GatewayCallbackMethodDoesNotExist $e) {
            $callbackSuccess = $order->paymentStatus() === PaymentStatus::Paid;
        }

        return Cache::lock("simple-commerce:order:{$order->id()}", 120)
            ->block(15, function () use ($order, $request, $callbackSuccess) {
                $order->fresh();

                if ($order->status() === OrderStatus::Cancelled) {
                    $this->forgetCart();

                    return $this->withErrors($request, __('This order has been cancelled. Please contact the store about your payment.'));
                }

                if (! $callbackSuccess || $order->paymentStatus() !== PaymentStatus::Paid) {
                    return $this->withErrors($request, "Order [{$order->get('title')}] has not been marked as paid yet.");
                }

                if ($order->status() === OrderStatus::Cart) {
                    $order
                        ->status(OrderStatus::Placed)
                        ->save();
                }

                $this->forgetCart();

                return $this->withSuccess($request, [
                    'success' => __('Checkout Complete!'),
                    'cart' => $this->filterCustomerInformation($order, $order->toAugmentedArray()),
                    'is_checkout_request' => true,
                ]);
            });
    }
}
