<?php

namespace DuncanMcClean\SimpleCommerce\Orders\Checkout;

use Closure;
use DuncanMcClean\SimpleCommerce\Contracts\Order;

class RedeemCoupon
{
    public function handle(Order $order, Closure $next)
    {
        if (($coupon = $order->coupon()) && $order->get('redeemed_coupon') !== $coupon->id()) {
            $coupon->redeem();
            $order
                ->set('redeemed_coupon', $coupon->id())
                ->save();
        }

        return $next($order);
    }
}
