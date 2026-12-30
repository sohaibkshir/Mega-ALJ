<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custody_items', function (Blueprint $table) {
            $table->unsignedBigInteger('sold_qty')->default(0)->after('returned_qty');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('custody_item_id')
                ->nullable()
                ->after('invoice_no')
                ->constrained('custody_items')
                ->restrictOnDelete();
            $table->string('technician_name')->nullable()->after('customer');
        });

        $permId = DB::table('permissions')->where('key', 'custody.sell')->value('id');

        if (! $permId) {
            $permId = DB::table('permissions')->insertGetId([
                'key' => 'custody.sell',
                'label' => 'البيع من عهدة الفنيين',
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
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['custody_item_id']);
            $table->dropColumn(['custody_item_id', 'technician_name']);
        });

        Schema::table('custody_items', function (Blueprint $table) {
            $table->dropColumn('sold_qty');
        });

        $permId = DB::table('permissions')->where('key', 'custody.sell')->value('id');

        if ($permId) {
            DB::table('user_permissions')->where('permission_id', $permId)->delete();
            DB::table('permissions')->where('id', $permId)->delete();
        }
    }
};
