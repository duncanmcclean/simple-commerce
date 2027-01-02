<?php

use DuncanMcClean\SimpleCommerce\Modifiers\Currency as CurrencyModifier;

beforeEach(function (): void {
    $this->modifier = new CurrencyModifier;
});

test('can convert value into currency string', function (): void {
    $modifier = $this->modifier->index(1557, [], []);

    expect('£15.57')->toBe($modifier);
});
