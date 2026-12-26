<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custodies', function (Blueprint $table) {
            $table->id();
            $table->string('technician_name');
            $table->foreignId('delivered_by')->constrained('users');
            $table->timestamp('delivered_at');
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('custody_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custody_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->unsignedBigInteger('qty');
            $table->unsignedBigInteger('consumed_qty')->default(0);
            $table->unsignedBigInteger('returned_qty')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custody_items');
        Schema::dropIfExists('custodies');
    }
};
