<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Product;
use App\Models\RechargePoint;
use App\Models\RechargeStatement;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RechargeReportsAndBackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    private function userWithPermissions(array $keys): User
    {
        $user = User::factory()->create();
        $ids = Permission::query()->whereIn('key', $keys)->pluck('id');
        $user->permissions()->attach($ids);

        return $user;
    }

    public function test_recharge_point_statement_commission_and_payment_flow(): void
    {
        $user = $this->userWithPermissions(['recharge.manage']);

        $this->actingAs($user)->post('/recharge/points', [
            'name' => 'نقطة الأندلس',
            'username' => 'pos_andalus',
            'phone' => '0920000000',
            'commission_type' => 'percent',
            'commission_value' => 5,
        ])->assertRedirect('/recharge');

        $point = RechargePoint::firstOrFail();
        $this->assertSame(500, $point->commission_value);

        $this->actingAs($user)->post('/recharge/statements', [
            'recharge_point_id' => $point->id,
            'month' => '2026-12',
            'gross_amount' => 1000,
        ])->assertRedirect('/recharge');

        $statement = RechargeStatement::firstOrFail();
        // 1,000,000 dirhams gross, 5% = 50,000 commission, 950,000 net
        $this->assertSame(1000000, $statement->gross_amount);
        $this->assertSame(50000, $statement->commission_amount);
        $this->assertSame(950000, $statement->net_amount);

        // Overpayment rejected
        $this->actingAs($user)->post("/recharge/statements/{$statement->id}/pay", [
            'amount' => 960,
            'method' => 'cash',
        ])->assertSessionHasErrors('recharge');

        // Full payment
        $this->actingAs($user)->post("/recharge/statements/{$statement->id}/pay", [
            'amount' => 950,
            'method' => 'cash',
        ])->assertRedirect('/recharge');

        $this->assertSame('paid', $statement->fresh()->status);
    }

    public function test_reports_page_enforces_permission_and_hides_cost_without_view_cost(): void
    {
        $noReport = $this->userWithPermissions(['sales.create']);
        $this->actingAs($noReport)->get('/reports')->assertForbidden();

        $product = Product::create([
            'name' => 'راوتر',
            'unit' => 'قطعة',
            'price' => 150000,
            'cost' => 110000,
            'max_discount' => 10000,
            'min_stock' => 5000,
        ]);
        StockMovement::create(['product_id' => $product->id, 'qty' => 20000, 'type' => 'purchase']);

        $seller = $this->userWithPermissions(['sales.create', 'reports.view']);
        $this->actingAs($seller)->post('/sales', [
            'method' => 'cash',
            'items' => [['id' => $product->id, 'qty' => 1, 'discount' => 0]],
        ]);

        $this->actingAs($seller)
            ->get('/reports')
            ->assertOk()
            ->assertSee('150.000')
            ->assertDontSee('صافي الربح التقديري');

        $gm = $this->userWithPermissions(['reports.view', 'products.view_cost']);
        $this->actingAs($gm)
            ->get('/reports')
            ->assertOk()
            ->assertSee('صافي الربح التقديري')
            ->assertSee('40.000');
    }

    public function test_encrypted_backup_and_verify_commands_work_for_sqlite(): void
    {
        $tempDb = storage_path('framework/testing/backup_test.sqlite');
        $tempBackupDir = storage_path('framework/testing/backups');
        File::ensureDirectoryExists(dirname($tempDb));
        File::deleteDirectory($tempBackupDir);
        File::put($tempDb, 'SQLite format 3'.str_repeat("\0", 100));

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $tempDb);
        Config::set('backup.path', $tempBackupDir);
        Config::set('backup.encryption_key', 'test-backup-secret-key');

        $this->artisan('app:backup-db')->assertExitCode(0);
        $this->artisan('app:backup-verify')->assertExitCode(0);

        File::delete($tempDb);
        File::deleteDirectory($tempBackupDir);
    }
}
