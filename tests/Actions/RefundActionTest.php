<?php

use DuncanMcClean\SimpleCommerce\Actions\RefundAction;
use DuncanMcClean\SimpleCommerce\Facades\Order;
use DuncanMcClean\SimpleCommerce\Facades\Product;
use DuncanMcClean\SimpleCommerce\Gateways\Builtin\DummyGateway;
use DuncanMcClean\SimpleCommerce\Orders\OrderStatus;
use DuncanMcClean\SimpleCommerce\Orders\PaymentStatus;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\Stache;
use Statamic\Facades\User;

beforeEach(function (): void {
    $this->action = new RefundAction;
});

test('is visible to paid and non refunded order', function (): void {
    $order = Order::make()->status(OrderStatus::Placed)->paymentStatus(PaymentStatus::Paid);
    $order->save();

    $action = $this->action->visibleTo($order->resource());

    expect($action)->toBeTrue();
})->skip();

test('is not visible to unpaid orders', function (): void {
    $order = Order::make()->status(OrderStatus::Cart)->paymentStatus(PaymentStatus::Unpaid);
    $order->save();

    $action = $this->action->visibleTo($order->resource());

    expect($action)->toBeFalse();
})->skip();

test('is not visible to already refunded orders', function (): void {
    $order = Order::make()->paymentStatus(PaymentStatus::Refunded);

    $order->save();

    $action = $this->action->visibleTo($order->resource());

    expect($action)->toBeFalse();
})->skip();

test('is not visible to products', function (): void {
    $product = Product::make()
        ->price(1200)
        ->data([
            'title' => 'Medium Jumper',
        ]);

    $product->save();

    $action = $this->action->visibleTo($product->resource());

    expect($action)->toBeFalse();
})->skip();

test('is not able to be run in bulk', function (): void {
    $order = Order::make()->paymentStatus(PaymentStatus::Refunded);

    $order->save();

    $action = $this->action->visibleToBulk([$order->resource()]);

    expect($action)->toBeFalse();
})->skip();

test('can be run by users who can edit orders', function (): void {
    Role::make('order-editor')->permissions(['access cp', 'view orders entries', 'edit orders entries'])->save();

    $user = tap(User::make()->assignRole('order-editor'))->save();
    $order = tap(Entry::make()->collection('orders')->id(Stache::generateId()))->save();

    expect($this->action->authorize($user, $order))->toBeTrue();
});

test('cant be run by users who can only view orders', function (): void {
    Role::make('order-viewer')->permissions(['access cp', 'view orders entries'])->save();

    $user = tap(User::make()->assignRole('order-viewer'))->save();
    $order = tap(Entry::make()->collection('orders')->id(Stache::generateId()))->save();

    expect($this->action->authorize($user, $order))->toBeFalse();
});

test('order can be refunded', function (): void {
    Collection::make('orders')->save();

    $order = Entry::make()
        ->collection('orders')
        ->id(Stache::generateId())
        ->merge([
            'status' => OrderStatus::Placed,
            'payment_status' => PaymentStatus::Paid,
            'gateway' => [
                'use' => DummyGateway::handle(),
                'data' => [
                    'id' => '123456789abcdefg',
                ],
            ],
        ]);

    $order->save();

    $this->action->run([$order], null);

    $order->fresh();

    expect('refunded')->toBe($order->data()->get('payment_status'));
    $this->assertArrayHasKey('refund', $order->data()->get('gateway'));
});
