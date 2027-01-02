<?php

use DuncanMcClean\SimpleCommerce\Facades\TaxCategory;
use DuncanMcClean\SimpleCommerce\Facades\TaxRate;
use DuncanMcClean\SimpleCommerce\Facades\TaxZone;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Role;
use Statamic\Facades\User;

beforeEach(function (): void {
    collect(File::allFiles(base_path('content/simple-commerce/tax-zones')))
        ->each(function ($file): void {
            File::delete($file);
        });
});

test('can get index', function (): void {
    TaxZone::make()
        ->name('United Kingdom (apart from the fact Scotland wants to leave)')
        ->country('GB')
        ->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/zones')
        ->assertOk()
        ->assertSee('United Kingdom (apart from the fact')
        ->assertSee('United Kingdom');
});

test('can create tax zone', function (): void {
    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/zones/create')
        ->assertOk()
        ->assertSee('Create Tax Zone');
});

test('can store tax zone', function (): void {
    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/tax/zones/create', [
            'name' => 'Special Products',
            'country' => ['DE'],
        ])
        ->assertJsonStructure(['redirect'])
        ->assertSessionHasNoErrors();
});

test('cant store tax zone when there is already a tax zone covering the same country', function (): void {
    TaxZone::make()
        ->id('the-us')
        ->name('The US')
        ->country('US')
        ->save();

    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/tax/zones/create', [
            'name' => 'United States',
            'country' => ['US'],
        ])
        ->assertSessionHasErrors();
});

test('cant store tax zone when there is already a tax zone covering the same country and region', function (): void {
    TaxZone::make()
        ->id('the-us')
        ->name('The Alaska State')
        ->country('US')
        ->region('us-ak')
        ->save();

    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/tax/zones/create', [
            'name' => 'Alaska',
            'country' => ['US'],
            'region' => 'us-ak',
        ])
        ->assertSessionHasErrors();
});

test('can edit tax zone', function (): void {
    TaxZone::make()
        ->id('united-kingdom')
        ->name('United Kingdom (apart from the fact Scotland wants to leave)')
        ->country('GB')
        ->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/zones/united-kingdom/edit')
        ->assertOk()
        ->assertSee('United Kingdom (apart from the fact')
        ->assertSee('United Kingdom');
});

test('can update tax zone', function (): void {
    TaxZone::make()
        ->id('united-kingdom')
        ->name('United Kingdom (apart from the fact Scotland wants to leave)')
        ->country('GB')
        ->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/tax/zones/united-kingdom/edit', [
            'name' => 'The United Kingdom of Scotland, Northern Ireland, Wales and England',
            'country' => ['GB'],
        ])
        ->assertJson([]);
});

test('cant update tax zone when there is already a tax zone covering the same country', function (): void {
    // The one for editing
    TaxZone::make()
        ->id('united-states')
        ->name('United States')
        ->country('US')
        ->save();

    // The one we're checking doesn't already exist
    TaxZone::make()
        ->id('the-us')
        ->name('The US')
        ->country('US')
        ->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/tax/zones/united-states/edit', [
            'name' => 'United States',
            'country' => ['US'],
        ])
        ->assertSessionHasErrors();
});

test('cant update tax zone when there is already a tax zone covering the same country and region', function (): void {
    // The one for editing
    TaxZone::make()
        ->id('alaska')
        ->name('Alaska')
        ->country('US')
        ->region('us-ak')
        ->save();

    // The one we're checking doesn't already exist
    TaxZone::make()
        ->id('alaska-us')
        ->name('Alaska US')
        ->country('US')
        ->region('us-ak')
        ->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/tax/zones/alaska/edit', [
            'name' => 'Alaska',
            'country' => ['US'],
            'region' => 'us-ak',
        ])
        ->assertSessionHasErrors();
});

test('can destroy tax zone', function (): void {
    TaxZone::make()
        ->id('the-states')
        ->name('United States')
        ->country('US')
        ->save();

    $this
        ->actingAs(user())
        ->delete('/cp/simple-commerce/tax/zones/the-states/delete')
        ->assertJson(['success' => true]);
});

/**
 * This test ensures that any rates belonging to this tax zone
 * are cleaned up during the delete process.
 */
test('can destroy tax zone and delete assosiated rates', function (): void {
    TaxZone::make()
        ->id('the-states')
        ->name('United States')
        ->country('US')
        ->save();

    $taxCategory = TaxCategory::make()->id('abc')->name('General products');
    $taxCategory->save();

    $taxRate = TaxRate::make()->id('123')->name('US General products')->category('abc')->zone('the-states');
    $taxRate->save();

    expect($taxRate->path())->toBeFile();

    $this
        ->actingAs(user())
        ->delete('/cp/simple-commerce/tax/zones/the-states/delete')
        ->assertJson(['success' => true]);

    $this->assertFileDoesNotExist($taxRate->path());
});

test('cant access tax zones without permission', function (string $method, string $uri, string $permission): void {
    $permissions = collect(['view tax zones', 'edit tax zones', 'create tax zones', 'delete tax zones'])
        ->reject($permission)
        ->prepend('access cp')
        ->all();

    Role::make('restricted')->permissions($permissions)->save();

    $this
        ->actingAs(tap(User::make()->assignRole('restricted'))->save())
        ->json($method, $uri)
        ->assertForbidden();
})->with([
    ['get', '/cp/simple-commerce/tax/zones', 'view tax zones'],
    ['get', '/cp/simple-commerce/tax/zones/create', 'create tax zones'],
    ['post', '/cp/simple-commerce/tax/zones/create', 'create tax zones'],
    ['get', '/cp/simple-commerce/tax/zones/abc/edit', 'edit tax zones'],
    ['patch', '/cp/simple-commerce/tax/zones/abc/edit', 'edit tax zones'],
    ['delete', '/cp/simple-commerce/tax/zones/abc/delete', 'delete tax zones'],
]);
