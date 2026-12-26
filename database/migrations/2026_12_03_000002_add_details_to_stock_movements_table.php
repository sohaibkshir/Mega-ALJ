<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('type')->default('sale')->after('qty');
            $table->foreignId('user_id')->nullable()->after('sale_id')->constrained()->nullOnDelete();
            $table->string('notes')->nullable()->after('user_id');

            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIndex(['type']);
            $table->dropColumn(['type', 'user_id', 'notes']);
        });
    }
};
