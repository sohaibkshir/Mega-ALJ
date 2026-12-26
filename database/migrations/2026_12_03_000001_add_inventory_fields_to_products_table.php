<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('min_stock')->default(0)->after('max_discount');
            $table->boolean('is_active')->default(true)->after('min_stock');
            $table->nullableTimestamps();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['min_stock', 'is_active', 'created_at', 'updated_at']);
        });
    }
};
