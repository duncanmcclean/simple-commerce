<?php

use DuncanMcClean\SimpleCommerce\Facades\TaxCategory;
use DuncanMcClean\SimpleCommerce\Facades\TaxRate;
use DuncanMcClean\SimpleCommerce\Facades\TaxZone;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Role;
use Statamic\Facades\User;

beforeEach(function (): void {
    collect(File::allFiles(base_path('content/simple-commerce/tax-rates')))
        ->each(function ($file): void {
            File::delete($file);
        });
});

test('can get index', function (): void {
    TaxZone::make()->id('the-uk')->name('The UK')->country('GB')->save();
    TaxCategory::make()->id('standard')->name('Standard Products')->description('For all the standard products')->save();

    TaxRate::make()
        ->name('UK - Standard Products')
        ->rate(20)
        ->zone('the-uk')
        ->category('standard')
        ->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/rates')
        ->assertOk()
        ->assertSee('UK - Standard Products');
});

test('can create tax rate', function (): void {
    TaxCategory::make()->id('standard')->name('Standard Products')->description('For all the standard products')->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/rates/create?taxCategory=standard')
        ->assertOk()
        ->assertSee('Create Tax Rate');
});

test('can store tax rate', function (): void {
    TaxZone::make()->id('the-uk')->name('The UK')->country('GB')->save();
    TaxCategory::make()->id('special')->name('Special Products')->description('For all the special products')->save();

    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/tax/rates/create', [
            'name' => 'UK - Special',
            'rate' => 5,
            'zone' => 'the-uk',
            'include_in_price' => 'true',
        ], ['referer' => '/cp/simple-commerce/tax/rates/create?taxCategory=special'])
        ->assertJsonStructure(['redirect']);
});

test('can edit tax rate', function (): void {
    TaxZone::make()->id('the-uk')->name('The UK')->country('GB')->save();
    TaxCategory::make()->id('standard')->name('Standard Products')->description('For all the standard products')->save();

    TaxRate::make()
        ->id('uk-standard-products')
        ->name('UK - Standard Products')
        ->rate(20)
        ->zone('the-uk')
        ->category('standard')
        ->includeInPrice(true)
        ->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/rates/uk-standard-products/edit')
        ->assertOk()
        ->assertSee('UK - Standard Products');
});

test('can update tax rate', function (): void {
    TaxZone::make()->id('the-uk')->name('The UK')->country('GB')->save();
    TaxCategory::make()->id('standard')->name('Standard Products')->description('For all the standard products')->save();

    TaxRate::make()
        ->id('uk-standard-products')
        ->name('UK - Standard Products')
        ->rate(20)
        ->zone('the-uk')
        ->category('standard')
        ->includeInPrice(false)
        ->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/tax/rates/uk-standard-products/edit', [
            'name' => 'UK - Standard Products (15% for COVID)',
            'rate' => 15,
            'zone' => 'the-uk',
            'include_in_price' => 'true',
        ])
        ->assertJson([]);
});

test('can destroy tax rate', function (): void {
    TaxZone::make()->id('the-uk')->name('The UK')->country('GB')->save();
    TaxCategory::make()->id('standard')->name('Standard Products')->description('For all the standard products')->save();

    TaxRate::make()
        ->id('uk-standard-products')
        ->name('UK - Standard Products')
        ->rate(20)
        ->zone('the-uk')
        ->category('standard')
        ->save();

    $this
        ->actingAs(user())
        ->delete('/cp/simple-commerce/tax/rates/uk-standard-products/delete')
        ->assertJson(['success' => true]);
});

test('cant access tax rates without permission', function (string $method, string $uri, string $permission): void {
    $permissions = collect(['view tax rates', 'edit tax rates', 'create tax rates', 'delete tax rates'])
        ->reject($permission)
        ->prepend('access cp')
        ->all();

    Role::make('restricted')->permissions($permissions)->save();

    $this
        ->actingAs(tap(User::make()->assignRole('restricted'))->save())
        ->json($method, $uri)
        ->assertForbidden();
})->with([
    ['get', '/cp/simple-commerce/tax/rates', 'view tax rates'],
    ['get', '/cp/simple-commerce/tax/rates/create', 'create tax rates'],
    ['post', '/cp/simple-commerce/tax/rates/create', 'create tax rates'],
    ['get', '/cp/simple-commerce/tax/rates/abc/edit', 'edit tax rates'],
    ['patch', '/cp/simple-commerce/tax/rates/abc/edit', 'edit tax rates'],
    ['delete', '/cp/simple-commerce/tax/rates/abc/delete', 'delete tax rates'],
]);
