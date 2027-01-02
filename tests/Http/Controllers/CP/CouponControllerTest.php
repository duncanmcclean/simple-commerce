<?php

use DuncanMcClean\SimpleCommerce\Facades\Coupon;
use Statamic\Facades\Role;
use Statamic\Facades\User;

beforeEach(function (): void {
    Coupon::all()->each->delete();
});

test('can get index', function (): void {
    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/coupons')
        ->assertOk();
});

test('can create coupon', function (): void {
    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/coupons/create')
        ->assertOk()
        ->assertSee('Create Coupon');
});

test('can store coupon', function (): void {
    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/coupons', [
            'code' => 'thursday-thirty',
            'type' => 'percentage',
            'value' => [
                'mode' => 'percentage',
                'value' => 30,
            ],
            'description' => '30% discount on a Thursday!',
            'minimum_cart_value' => '65.00',
            'expires_at' => null,
            'customer_eligibility' => 'all',
        ])
        ->assertJsonStructure([
            'redirect',
        ])
        ->assertSessionHasNoErrors();

    $coupon = Coupon::findByCode('thursday-thirty');

    expect(30)->toBe($coupon->value());
    expect('30% discount on a Thursday!')->toBe($coupon->get('description'));
    expect(6500)->toBe($coupon->get('minimum_cart_value'));
});

test('can store coupon with expiry date', function (): void {
    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/coupons', [
            'code' => 'thursday-thirty-two',
            'type' => 'percentage',
            'value' => [
                'mode' => 'percentage',
                'value' => 32,
            ],
            'description' => '30% discount on a Thursday!',
            'minimum_cart_value' => '65.00',
            'expires_at' => '2024-01-01T00:00:00.000Z',
            'customer_eligibility' => 'all',
        ])
        ->assertJsonStructure([
            'redirect',
        ])
        ->assertSessionHasNoErrors();

    $coupon = Coupon::findByCode('thursday-thirty-two');

    expect($coupon->get('expires_at'))->toBe('2024-01-01 00:00');
});

test('cant store coupon where a coupon already exists with the provided code', function (): void {
    Coupon::make()
        ->id('random-id')
        ->code('tuesday-subway')
        ->value(50)
        ->type('percentage')
        ->data([
            'description' => 'Fifty Friday',
            'redeemed' => 0,
            'minimum_cart_value' => null,
            'customer_eligibility' => 'all',
        ])
        ->save();

    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/coupons', [
            'code' => 'tuesday-subway',
            'type' => 'percentage',
            'value' => [
                'mode' => 'percentage',
                'value' => 30,
            ],
            'description' => '30% discount on a Tuesday!',
            'customer_eligibility' => 'all',
        ])
        ->assertSessionHasErrors('code');
});

test('cant store coupon if type is percentage and value is greater than 100', function (): void {
    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/coupons', [
            'code' => 'thursday-thirty',
            'type' => 'percentage',
            'value' => [
                'mode' => 'percentage',
                'value' => 150,
            ],
            'description' => '30% discount on a Thursday!',
        ])
        ->assertSessionHasErrors();
});

test('can edit coupon', function (): void {
    $coupon = Coupon::make()
        ->id('random-id')
        ->code('fifty-friday')
        ->value(50)
        ->type('percentage')
        ->data([
            'description' => 'Fifty Friday',
            'redeemed' => 0,
            'minimum_cart_value' => null,
        ]);

    $coupon->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/coupons/random-id/edit')
        ->assertOk()
        ->assertSee('Edit Coupon')
        ->assertSee('Fifty Friday');
});

test('can update coupon', function (): void {
    $coupon = Coupon::make()
        ->id('random-id')
        ->code('fifty-friday')
        ->value(50)
        ->type('percentage')
        ->data([
            'description' => 'Fifty Friday',
            'redeemed' => 0,
            'minimum_cart_value' => null,
            'customer_eligibility' => 'all',
        ]);

    $coupon->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/coupons/random-id', [
            'code' => 'fifty-friday',
            'type' => 'percentage',
            'value' => [
                'mode' => 'percentage',
                'value' => 51,
            ],
            'description' => 'You can actually get a 51% discount on Friday!',
            'minimum_cart_value' => '76.00',
            'expires_at' => null,
            'customer_eligibility' => 'all',
        ])
        ->assertJson([]);

    $coupon->fresh();

    expect(51)->toBe($coupon->value());
    expect('You can actually get a 51% discount on Friday!')->toBe($coupon->get('description'));
    expect(7600)->toBe($coupon->get('minimum_cart_value'));
});

test('can update coupon with expiry date', function (): void {
    $coupon = Coupon::make()
        ->id('random-id')
        ->code('fifty-friday')
        ->value(50)
        ->type('percentage')
        ->data([
            'description' => 'Fifty Friday',
            'redeemed' => 0,
            'minimum_cart_value' => null,
            'customer_eligibility' => 'all',
        ]);

    $coupon->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/coupons/random-id', [
            'code' => 'fifty-friday',
            'type' => 'percentage',
            'value' => [
                'mode' => 'percentage',
                'value' => 51,
            ],
            'description' => 'You can actually get a 51% discount on Friday!',
            'minimum_cart_value' => '76.00',
            'expires_at' => '2024-01-01T00:00:00.000Z',
            'customer_eligibility' => 'all',
        ])
        ->assertJson([]);

    $coupon->fresh();

    expect($coupon->get('expires_at'))->toBe('2024-01-01 00:00');
});

test('cant update coupon if type is percentage and value is greater than 100', function (): void {
    $coupon = Coupon::make()
        ->id('random-id')
        ->code('fifty-friday')
        ->value(50)
        ->type('percentage')
        ->data([
            'description' => 'Fifty Friday',
            'redeemed' => 0,
            'minimum_cart_value' => null,
            'customer_eligibility' => 'all',
        ]);

    $coupon->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/coupons/random-id', [
            'code' => 'fifty-friday',
            'type' => 'percentage',
            'value' => [
                'mode' => 'percentage',
                'value' => 110,
            ],
            'description' => 'You can actually get a 51% discount on Friday!',
            'customer_eligibility' => 'all',
        ])
        ->assertSessionHasErrors();

    $coupon->fresh();

    expect(50)->toBe($coupon->value());
    expect('Fifty Friday')->toBe($coupon->get('description'));
});

test('cant access coupons without permission', function (string $method, string $uri, string $permission): void {
    $permissions = collect(['view coupons', 'edit coupons', 'create coupons', 'delete coupons'])
        ->reject($permission)
        ->prepend('access cp')
        ->all();

    Role::make('restricted')->permissions($permissions)->save();

    $this
        ->actingAs(tap(User::make()->assignRole('restricted'))->save())
        ->json($method, $uri)
        ->assertForbidden();
})->with([
    ['get', '/cp/simple-commerce/coupons', 'view coupons'],
    ['get', '/cp/simple-commerce/coupons/create', 'create coupons'],
    ['post', '/cp/simple-commerce/coupons', 'create coupons'],
    ['get', '/cp/simple-commerce/coupons/abc/edit', 'edit coupons'],
    ['patch', '/cp/simple-commerce/coupons/abc', 'edit coupons'],
]);
