<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('order_status')->default('cart')->after('id');
            $table->string('payment_status')->default('unpaid')->after('order_status');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('order_status');
            $table->dropColumn('payment_status');
        });
    }
};
