<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('unit');
            foreach (['price', 'cost', 'max_discount'] as $c) $t->unsignedBigInteger($c);
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id'); $t->bigInteger('qty'); $t->foreignId('sale_id')->nullable(); $t->timestamps();
        });
        Schema::create('sales', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('invoice_no')->nullable()->unique();
            $t->string('contract_no')->nullable(); $t->string('customer')->nullable();
            $t->string('method'); $t->string('status'); $t->unsignedBigInteger('total'); $t->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('sale_id'); $t->foreignId('product_id');
            foreach (['qty', 'price', 'cost', 'discount'] as $c) $t->unsignedBigInteger($c);
        });
    }
};
