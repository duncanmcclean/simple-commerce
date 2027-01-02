<?php

namespace DuncanMcClean\SimpleCommerce\Orders\Checkout;

use Illuminate\Pipeline\Pipeline;

class CheckoutPipeline extends Pipeline
{
    protected $pipes = [
        RedeemCoupon::class,
        StoreCustomerOrders::class,
        UpdateProductStock::class,
        HandleDigitalProducts::class,
    ];
}
