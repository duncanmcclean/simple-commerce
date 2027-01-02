<?php

use DuncanMcClean\SimpleCommerce\Fieldtypes\ShippingMethodFieldtype;
use DuncanMcClean\SimpleCommerce\Shipping\FreeShipping;
use DuncanMcClean\SimpleCommerce\Tests\Helpers\Invader;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Statamic\CP\Column;

beforeEach(function (): void {
    $this->fieldtype = new ShippingMethodFieldtype;
});

test('can get config field items', function (): void {
    $configFieldItems = (new Invader($this->fieldtype))->configFieldItems();

    expect($configFieldItems)->toBeArray();
});

test('can get index items', function (): void {
    $getIndexItems = $this->fieldtype->getIndexItems(new Request);

    expect($getIndexItems instanceof Collection)->toBeTrue();

    $this->assertSame($getIndexItems->last(), [
        'id' => FreeShipping::class,
        'name' => 'Free Shipping',
        'title' => 'Free Shipping',
    ]);
});

test('can get columns', function (): void {
    $getColumns = (new Invader($this->fieldtype))->getColumns();

    expect($getColumns)->toBeArray();

    expect($getColumns[0] instanceof Column)->toBeTrue();
    expect('name')->toBe($getColumns[0]->field());
    expect('Name')->toBe($getColumns[0]->label());
});

test('can return as item array', function (): void {
    $toItemArray = $this->fieldtype->toItemArray(FreeShipping::handle());

    expect($toItemArray)->toBeArray();

    $this->assertSame($toItemArray, [
        'id' => 'free_shipping',
        'title' => 'Free Shipping',
    ]);
});

test('can preprocess index', function (): void {
    $preProcessIndex = $this->fieldtype->preProcessIndex(FreeShipping::handle());

    expect($preProcessIndex)->toBeString();
    expect('Free Shipping')->toBe($preProcessIndex);
});

test('can preprocess index with no shipping method', function (): void {
    $preProcessIndex = $this->fieldtype->preProcessIndex(null);

    expect($preProcessIndex)->toBeNull();
});
