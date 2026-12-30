<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\CustodyController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InstallmentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RechargeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkOrderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Auth routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    // Phase 4: POS, Sales & Approvals
    Route::get('/', [SaleController::class, 'index'])->name('sales.pos');
    Route::get('/customers/suggest', [SaleController::class, 'suggestCustomers'])->name('customers.suggest');
    Route::get('/sales', [SaleController::class, 'list'])->name('sales.index');
    Route::post('/sales', [SaleController::class, 'store'])->name('sales.store');
    Route::post('/sales/{id}/cancel', [SaleController::class, 'cancel'])->name('sales.cancel');
    Route::get('/sales/{id}', [SaleController::class, 'invoice'])->name('sales.invoice');

    // Phase 5: Credit & Installments
    Route::get('/installments', [InstallmentController::class, 'index'])->name('installments.index');
    Route::get('/installments/details', [InstallmentController::class, 'show'])->name('installments.show');
    Route::post('/installments/{installment}/pay', [InstallmentController::class, 'payInstallment'])->name('installments.pay');
    Route::post('/credits/{sale}/pay', [InstallmentController::class, 'payCredit'])->name('credits.pay');

    // Phase 1: Users, Permissions & Audit Log
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::post('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
    Route::get('/users/{user}/permissions', [UserController::class, 'editPermissions'])->name('users.permissions.edit');
    Route::post('/users/{user}/permissions', [UserController::class, 'updatePermissions'])->name('users.permissions.update');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');

    // Phase 2: Products, Stock & Technician Custody
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');

    Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
    Route::post('/stock/purchase', [StockController::class, 'purchase'])->name('stock.purchase');
    Route::post('/stock/adjust', [StockController::class, 'adjust'])->name('stock.adjust');

    Route::get('/stock/stocktakes', [StocktakeController::class, 'index'])->name('stocktakes.index');
    Route::post('/stock/stocktakes', [StocktakeController::class, 'store'])->name('stocktakes.store');
    Route::post('/stock/stocktakes/{stocktake}/apply', [StocktakeController::class, 'apply'])->name('stocktakes.apply');
    Route::post('/stock/stocktakes/{stocktake}/cancel', [StocktakeController::class, 'cancel'])->name('stocktakes.cancel');

    Route::get('/custodies', [CustodyController::class, 'index'])->name('custodies.index');
    Route::post('/custodies', [CustodyController::class, 'store'])->name('custodies.store');
    Route::get('/custodies/{custody}/receipt', [CustodyController::class, 'receipt'])->name('custodies.receipt');
    Route::post('/custodies/items/{custodyItem}/return', [CustodyController::class, 'returnItem'])->name('custodies.return-item');
    Route::get('/custodies/items/{custodyItem}/sell', [CustodyController::class, 'sellForm'])->name('custodies.sell-form');
    Route::post('/custodies/items/{custodyItem}/sell', [CustodyController::class, 'sell'])->name('custodies.sell');

    // Phase 3: Customers & Contract Binding (Read-Only API)
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::post('/customers/{customer}/bind-contract', [CustomerController::class, 'bindContract'])->name('customers.bind-contract');
    Route::post('/customers/{customer}/correct-contract', [CustomerController::class, 'correctContract'])->name('customers.correct-contract');

    // Phase 6: Complaints & Work Orders
    Route::get('/complaints', [ComplaintController::class, 'index'])->name('complaints.index');
    Route::post('/complaints', [ComplaintController::class, 'store'])->name('complaints.store');
    Route::post('/complaints/{complaint}/resolve', [ComplaintController::class, 'resolve'])->name('complaints.resolve');
    Route::post('/complaints/{complaint}/escalate', [ComplaintController::class, 'escalate'])->name('complaints.escalate');

    Route::get('/work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
    Route::post('/work-orders', [WorkOrderController::class, 'store'])->name('work-orders.store');
    Route::post('/work-orders/{workOrder}/close', [WorkOrderController::class, 'close'])->name('work-orders.close');

    // Phase 7: Recharge Points
    Route::get('/recharge', [RechargeController::class, 'index'])->name('recharge.index');
    Route::post('/recharge/points', [RechargeController::class, 'storePoint'])->name('recharge.points.store');
    Route::post('/recharge/statements', [RechargeController::class, 'storeStatement'])->name('recharge.statements.store');
    Route::post('/recharge/statements/{statement}/pay', [RechargeController::class, 'payStatement'])->name('recharge.statements.pay');

    // Cash expenses are append-only; cancellations retain their audit trail.
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::post('/expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->name('expenses.cancel');

    // Phase 8: Reports
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{reportType}/print', [ReportController::class, 'print'])->name('reports.print');
});

// منظومة المشتركين الوهمية (للتجربة المحلية فقط)
if (app()->environment('local', 'testing') || app()->runningInConsole()) {
    Route::post('/demo-radius/get_user_by_username', function (Request $request) {
        $expectedKey = (string) config('radius.api_key');
        abort_unless($expectedKey !== '' && $request->header('X-Api-Key') === $expectedKey, 401);

        $names = [
            'MJ1001' => 'مشترك تجريبي أ',
            'MJ1002' => 'مشترك تجريبي ب',
            'MJ1003' => 'مشترك تجريبي ج',
            'MJ1004' => 'مشترك تجريبي د',
            'MJ1005' => 'مشترك تجريبي هـ',
            'MJ1006' => 'مشترك تجريبي و',
            'MJ1007' => 'مشترك تجريبي ز',
            'MJ1008' => 'مشترك تجريبي ح',
            'MJ1009' => 'مشترك تجريبي ط',
            'MJ1010' => 'مشترك تجريبي ي',
            'MJ1262' => 'مشترك تجريبي 1262',
        ];

        $name = $names[$request->input('username')] ?? null;

        return response()->json($name ? ['error' => false, 'data' => ['name' => $name]] : ['error' => true]);
    })->withoutMiddleware('web');
}
