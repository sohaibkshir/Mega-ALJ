<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class DemoSeeder extends Seeder {
    public function run(): void {
        foreach ([['راوتر','قطعة',150000,110000,10000,20], ['UPS','قطعة',220000,180000,15000,10], ['كابل','متر',2000,1200,300,500]] as [$n,$u,$p,$c,$m,$q]) {
            $id = DB::table('products')->insertGetId(['name'=>$n,'unit'=>$u,'price'=>$p,'cost'=>$c,'max_discount'=>$m]);
            DB::table('stock_movements')->insert(['product_id'=>$id,'qty'=>$q*1000,'created_at'=>now()]);
        }
    }
}
