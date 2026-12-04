<?php

namespace DuncanMcClean\SimpleCommerce\Http\Controllers\CP\Coupons;

use DuncanMcClean\SimpleCommerce\Coupons\CouponBlueprint;
use DuncanMcClean\SimpleCommerce\Facades\Coupon;
use Illuminate\Http\Request;
use Statamic\CP\PublishForm;
use Statamic\Facades\Scope;
use Statamic\Facades\User;
use Statamic\Support\Arr;
use Statamic\Support\Str;

class CouponController
{
    public function index(Request $request)
    {
        if (! User::current()->can('view coupons')) {
            abort(403);
        }

        $columns = CouponBlueprint::getBlueprint()
            ->fields()
            ->items()
            ->pluck('handle')
            ->map(function ($columnKey) {
                $field = CouponBlueprint::getBlueprint()->field($columnKey);

                return [
                    'handle' => $columnKey,
                    'title' => $field->display() ?? $field,
                ];
            })
            ->toArray();

        if (Coupon::query()->count() === 0) {
            return view('simple-commerce::cp.coupons.empty');
        }

        return view('simple-commerce::cp.coupons.index', [
            'couponsCount' => Coupon::all()->count(),
            'columns' => CouponBlueprint::getBlueprint()
                ->columns()
                ->filter(fn ($column) => in_array($column->field, collect($columns)->pluck('handle')->toArray()))
                ->rejectUnlisted()
                ->values(),
            'filters' => Scope::filters('simple-commerce.coupons'),
            'actionUrl' => cp_route('simple-commerce.coupons.actions.run'),
        ]);
    }

    public function create(Request $request)
    {
        if (! User::current()->can('create coupons')) {
            abort(403);
        }

        $blueprint = CouponBlueprint::getBlueprint();
        $blueprint = $blueprint->removeField('redeemed');

        return PublishForm::make($blueprint)
            ->title('Create Coupon')
            ->icon('taxonomies')
            ->submittingTo(cp_route('simple-commerce.coupons.store'), 'POST');
    }

    public function store(Request $request)
    {
        if (! User::current()->can('create coupons')) {
            abort(403);
        }

        $values = PublishForm::make(CouponBlueprint::getBlueprint())->submit($request->all());

        $coupon = Coupon::make()
            ->code(Str::upper($values['code']))
            ->type($values['type'])
            ->value($values['value'])
            ->data(Arr::except($values, ['code', 'type', 'value']));

        $coupon->save();

        return [
            'redirect' => $coupon->editUrl(),
        ];
    }

    public function edit(Request $request, $coupon)
    {
        if (! User::current()->can('edit coupons')) {
            abort(403);
        }

        $coupon = Coupon::find($coupon);

        if (! $coupon) {
            abort(404);
        }

        return PublishForm::make(CouponBlueprint::getBlueprint())
            ->title('Edit Coupon')
            ->icon('taxonomies')
            ->values($coupon->toArray())
            ->parent($coupon)
            ->submittingTo($coupon->updateUrl());
    }

    public function update(Request $request, $coupon)
    {
        if (! User::current()->can('edit coupons')) {
            abort(403);
        }

        $values = PublishForm::make(CouponBlueprint::getBlueprint())->submit($request->all());

        $coupon = Coupon::find($coupon);

        $coupon
            ->code(Str::upper($values['code']))
            ->type($values['type'])
            ->value($values['value'])
            ->data(Arr::except($values, ['code', 'type', 'value']))
            ->save();

        return [];
    }
}
