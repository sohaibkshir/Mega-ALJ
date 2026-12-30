<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('status')->default('draft');
            $table->string('notes')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stocktake_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained('stocktakes')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->bigInteger('system_qty');
            $table->bigInteger('actual_qty');
            $table->bigInteger('diff_qty');

            $table->unique(['stocktake_id', 'product_id']);
        });

        $permId = DB::table('permissions')->where('key', 'stock.stocktake')->value('id');

        if (! $permId) {
            $permId = DB::table('permissions')->insertGetId([
                'key' => 'stock.stocktake',
                'label' => 'جرد المخزن',
                'group' => 'المخزن',
            ]);
        }

        $admin = DB::table('users')->where('username', 'admin')->first();

        if ($admin) {
            $exists = DB::table('user_permissions')
                ->where('user_id', $admin->id)
                ->where('permission_id', $permId)
                ->exists();

            if (! $exists) {
                DB::table('user_permissions')->insert([
                    'user_id' => $admin->id,
                    'permission_id' => $permId,
                    'granted_by' => $admin->id,
                    'expires_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_items');
        Schema::dropIfExists('stocktakes');

        $permId = DB::table('permissions')->where('key', 'stock.stocktake')->value('id');

        if ($permId) {
            DB::table('user_permissions')->where('permission_id', $permId)->delete();
            DB::table('permissions')->where('id', $permId)->delete();
        }
    }
};
