<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class DemoCustomerSeeder extends Seeder
{
    public function run(): void
    {
        $demoCustomers = [
            ['contract_no' => 'MJ1001', 'name' => 'مشترك تجريبي أ', 'phone' => '0900001001'],
            ['contract_no' => 'MJ1002', 'name' => 'مشترك تجريبي ب', 'phone' => '0900001002'],
            ['contract_no' => 'MJ1003', 'name' => 'مشترك تجريبي ج', 'phone' => '0900001003'],
            ['contract_no' => 'MJ1004', 'name' => 'مشترك تجريبي د', 'phone' => '0900001004'],
            ['contract_no' => 'MJ1005', 'name' => 'مشترك تجريبي هـ', 'phone' => '0900001005'],
        ];

        foreach ($demoCustomers as $customer) {
            Customer::query()->updateOrCreate(
                ['contract_no' => $customer['contract_no']],
                [
                    'name' => $customer['name'],
                    'phone' => $customer['phone'],
                    'contract_locked_at' => now(),
                ],
            );
        }
    }
}
