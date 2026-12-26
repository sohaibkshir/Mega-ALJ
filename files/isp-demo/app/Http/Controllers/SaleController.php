<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    private function subscriber(?string $no): ?string {
        if (!$no) return null;
        $res = Http::asForm()->timeout(5)->withHeaders(['X-Api-Key' => 'demo-key'])
            ->post('http://127.0.0.1:8001/demo-radius/get_user_by_username', ['username' => $no]);
        return $res->json('error') === false ? $res->json('data.name') : null;
    }
    public function index(Request $r) {
        return view('pos', [
            'products' => DB::table('products')->get(['id', 'name', 'unit', 'price']), // بدون رأس المال
            'contract' => $r->query('contract'),
            'name' => $this->subscriber($r->query('contract')),
            'pending' => DB::table('sales')->where('status', 'pending')->get(),
        ]);
    }
    public function store(Request $r) {
        $d = $r->validate([
            'method' => 'required|in:cash,transfer,card', 'contract_no' => 'nullable|string|max:50',
            'items' => 'required|array', 'items.*.id' => 'nullable|exists:products,id',
            'items.*.qty' => 'nullable|numeric|gt:0', 'items.*.discount' => 'nullable|numeric|min:0',
        ]);
        $name = $this->subscriber($d['contract_no'] ?? null);
        if (!empty($d['contract_no']) && !$name) $this->fail('رقم العقد غير موجود');
        [$id, $status] = DB::transaction(function () use ($d, $name) {
            $lines = []; $total = 0; $status = 'completed';
            foreach ($d['items'] as $i) {
                if (empty($i['id']) || empty($i['qty'])) continue;
                $p = DB::table('products')->find($i['id']);
                $qty = (int) round($i['qty'] * 1000);
                $disc = (int) round(($i['discount'] ?? 0) * 1000);
                if ($p->unit === 'قطعة' && $qty % 1000) $this->fail('كمية القطع عدد صحيح');
                if ($disc > $p->price) $this->fail('التخفيض أكبر من السعر');
                if ($disc > $p->max_discount) $status = 'pending';
                $total += intdiv(($p->price - $disc) * $qty, 1000);
                $lines[] = ['product_id' => $p->id, 'qty' => $qty, 'price' => $p->price, 'cost' => $p->cost, 'discount' => $disc];
            }
            if (!$lines) $this->fail('اختر صنفاً وكمية');
            $id = DB::table('sales')->insertGetId([
                'contract_no' => $name ? $d['contract_no'] : null, 'customer' => $name,
                'method' => $d['method'], 'status' => 'pending', 'total' => $total, 'created_at' => now()]);
            foreach ($lines as $l) DB::table('sale_items')->insert($l + ['sale_id' => $id]);
            if ($status === 'completed') $this->complete($id);
            return [$id, $status];
        });
        return $status === 'completed' ? redirect("/sales/$id") : redirect('/')->with('msg', 'البيع ينتظر موافقة المدير');
    }
    public function approve(int $id) {
        abort_unless(session('role') === 'manager', 403);
        DB::transaction(function () use ($id) {
            abort_unless(DB::table('sales')->lockForUpdate()->find($id)?->status === 'pending', 409);
            $this->complete($id);
        });
        return redirect("/sales/$id");
    }
    private function complete(int $id): void {
        foreach (DB::table('sale_items')->where('sale_id', $id)->orderBy('product_id')->get() as $l) {
            DB::table('products')->lockForUpdate()->find($l->product_id);
            if (DB::table('stock_movements')->where('product_id', $l->product_id)->sum('qty') < $l->qty) $this->fail('الكمية غير متوفرة');
            DB::table('stock_movements')->insert(['product_id' => $l->product_id, 'qty' => -$l->qty, 'sale_id' => $id, 'created_at' => now()]);
        }
        $no = DB::table('sales')->lockForUpdate()->max('invoice_no') + 1;
        DB::table('sales')->where('id', $id)->update(['status' => 'completed', 'invoice_no' => $no]);
    }
    public function invoice(int $id) {
        $sale = DB::table('sales')->where('status', 'completed')->find($id) ?? abort(404);
        $items = DB::table('sale_items')->join('products', 'products.id', '=', 'product_id')
            ->where('sale_id', $id)->get(['name', 'unit', 'qty', 'sale_items.price', 'discount']);
        return view('invoice', compact('sale', 'items'));
    }
    private function fail(string $m): never { throw ValidationException::withMessages(['sale' => $m]); }
}
