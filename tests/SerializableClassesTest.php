<?php

use DuncanMcClean\SimpleCommerce\Coupons\Coupon;
use DuncanMcClean\SimpleCommerce\Tax\Standard\TaxCategory;
use DuncanMcClean\SimpleCommerce\Tax\Standard\TaxRate;
use DuncanMcClean\SimpleCommerce\Tax\Standard\TaxZone;
use DuncanMcClean\SimpleCommerce\Tests\TestCase;
use Illuminate\Support\Facades\Cache;

uses(TestCase::class);

test('stache items can be read back from the file cache', function (string $class): void {
    Cache::store('file')->put('serializable-classes-test', new $class);

    expect(Cache::store('file')->get('serializable-classes-test'))->toBeInstanceOf($class);
})->with([
    Coupon::class,
    TaxCategory::class,
    TaxRate::class,
    TaxZone::class,
]);
