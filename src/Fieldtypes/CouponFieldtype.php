<?php

namespace DuncanMcClean\SimpleCommerce\Fieldtypes;

use DuncanMcClean\SimpleCommerce\Facades\Coupon;
use Statamic\CP\Column;
use Statamic\Fieldtypes\Relationship;

class CouponFieldtype extends Relationship
{
    protected $canCreate = false;

    public function getIndexItems($request)
    {
        return Coupon::all()->map(function ($coupon) {
            return [
                'id' => $coupon->id(),
                'code' => $coupon->code(),
                'discount' => $coupon->discountText(),
                'redeemed' => $coupon->get('redeemed', 0).' times',
            ];
        })->values();
    }

    protected function getColumns()
    {
        return [
            Column::make('code')
                ->label(__('Code')),

            Column::make('discount')
                ->label(__('Discount')),

            Column::make('redeemed')
                ->label(__('Redeemed')),
        ];
    }

    public function toItemArray($id)
    {
        if (! $coupon = Coupon::find($id)) {
            return $this->invalidItemArray($id);
        }

        return [
            'id' => $coupon->id(),
            'title' => $coupon->code(),
        ];
    }

    public function preProcessIndex($data)
    {
        if (! $data) {
            return;
        }

        return collect($data)
            ->map(fn ($item) => Coupon::find($item))
            ->filter()
            ->map(fn ($coupon) => [
                'id' => $coupon->id(),
                'title' => $coupon->code(),
                'edit_url' => $coupon->editUrl(),
            ])
            ->values();
    }
}
