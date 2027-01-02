<?php

use DuncanMcClean\SimpleCommerce\Facades\TaxCategory;
use DuncanMcClean\SimpleCommerce\Facades\TaxRate;
use DuncanMcClean\SimpleCommerce\Facades\TaxZone;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Role;
use Statamic\Facades\User;

beforeEach(function (): void {
    if (File::exists(base_path('content/simple-commerce/tax-categories'))) {
        collect(File::allFiles(base_path('content/simple-commerce/tax-categories')))
            ->each(function ($file): void {
                File::delete($file);
            });
    }
});

test('can get index', function (): void {
    TaxCategory::make()
        ->name('General')
        ->description('For most products (except essential items)')
        ->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/categories')
        ->assertOk()
        ->assertSee('General');
});

test('can create tax category', function (): void {
    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/categories/create')
        ->assertOk();
});

test('can store tax category', function (): void {
    $this
        ->actingAs(user())
        ->post('/cp/simple-commerce/tax/categories/create', [
            'name' => 'Special Products',
            'description' => 'Products that are very special.',
        ])
        ->assertJsonStructure(['redirect']);
});

test('can edit tax category', function (): void {
    TaxCategory::make()
        ->id('hmmmm')
        ->name('Hmmmm')
        ->description('Thinking about something....')
        ->save();

    $this
        ->actingAs(user())
        ->get('/cp/simple-commerce/tax/categories/hmmmm/edit')
        ->assertOk()
        ->assertSee('Hmmmm')
        ->assertSee('Thinking about something....');
});

test('can update tax category', function (): void {
    TaxCategory::make()
        ->id('whoop')
        ->name('Whoop')
        ->description('Whoop whoop woop!')
        ->save();

    $this
        ->actingAs(user())
        ->patch('/cp/simple-commerce/tax/categories/whoop/edit', [
            'name' => 'Whoopsie',
            'description' => 'Whoopsie whoopsie whoopsie!',
        ])
        ->assertJson([]);
});

test('can destroy tax category', function (): void {
    TaxCategory::make()
        ->id('birthday')
        ->name('Birthday')
        ->description('Would you guess? Its my birthday.')
        ->save();

    $this
        ->actingAs(user())
        ->delete('/cp/simple-commerce/tax/categories/birthday/delete')
        ->assertJson(['success' => true]);
});

/**
 * This test ensures that any rates belonging to this tax category
 * are cleaned up during the delete process.
 */
test('can destroy tax category and delete assosiated rates', function (): void {
    TaxCategory::make()
        ->id('birthday')
        ->name('Birthday')
        ->description('Would you guess? Its my birthday.')
        ->save();

    $taxZone = TaxZone::make()->id('abc')->name('UK')->country('GB');
    $taxZone->save();

    $taxRate = TaxRate::make()->id('123')->name('UK Birthday')->category('birthday')->zone('abc');
    $taxRate->save();

    expect($taxRate->path())->toBeFile();

    $this
        ->actingAs(user())
        ->delete('/cp/simple-commerce/tax/categories/birthday/delete')
        ->assertJson(['success' => true]);

    $this->assertFileDoesNotExist($taxRate->path());
});

test('cant access tax categories without permission', function (string $method, string $uri, string $permission): void {
    $permissions = collect(['view tax categories', 'edit tax categories', 'create tax categories', 'delete tax categories'])
        ->reject($permission)
        ->prepend('access cp')
        ->all();

    Role::make('restricted')->permissions($permissions)->save();

    $this
        ->actingAs(tap(User::make()->assignRole('restricted'))->save())
        ->json($method, $uri)
        ->assertForbidden();
})->with([
    ['get', '/cp/simple-commerce/tax/categories', 'view tax categories'],
    ['get', '/cp/simple-commerce/tax/categories/create', 'create tax categories'],
    ['post', '/cp/simple-commerce/tax/categories/create', 'create tax categories'],
    ['get', '/cp/simple-commerce/tax/categories/abc/edit', 'edit tax categories'],
    ['patch', '/cp/simple-commerce/tax/categories/abc/edit', 'edit tax categories'],
    ['delete', '/cp/simple-commerce/tax/categories/abc/delete', 'delete tax categories'],
]);
