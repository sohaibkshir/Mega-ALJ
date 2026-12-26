<?php
use App\Http\Controllers\SaleController as S;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
abort_unless(app()->environment('local', 'testing') || app()->runningInConsole(), 403, 'Demo only');
Route::get('/', [S::class, 'index']);
Route::post('/sales', [S::class, 'store']);
Route::post('/sales/{id}/approve', [S::class, 'approve']);
Route::get('/sales/{id}', [S::class, 'invoice']);
Route::get('/as/{role}', function (string $role) {
    session(['role' => $role === 'manager' ? 'manager' : 'employee']);
    return redirect('/');
});
// منظومة المشتركين الوهمية
Route::post('/demo-radius/get_user_by_username', function (Request $r) {
    abort_unless($r->header('X-Api-Key') === 'demo-key', 401);
    $names = ['MJ1001' => 'مشترك تجريبي أ', 'MJ1002' => 'مشترك تجريبي ب'];
    $n = $names[$r->input('username')] ?? null;
    return response()->json($n ? ['error' => false, 'data' => ['name' => $n]] : ['error' => true]);
})->withoutMiddleware('web');
