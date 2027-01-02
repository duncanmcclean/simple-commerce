<?php

use DuncanMcClean\SimpleCommerce\Regions;

test('indonesia has 38 provinces', function (): void {
    $regions = Regions::findByCountry(['iso' => 'ID']);

    expect($regions)->toHaveCount(38);

    // The four provinces created in 2022 (UU 14, 15, 16 and 29 of 2022)
    expect(Regions::find('id-pd')['name'])->toBe('Papua Barat Daya');
    expect(Regions::find('id-pe')['name'])->toBe('Papua Pegunungan');
    expect(Regions::find('id-ps')['name'])->toBe('Papua Selatan');
    expect(Regions::find('id-pt')['name'])->toBe('Papua Tengah');
});
