<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['key' => 'users.manage', 'label' => 'إدارة المستخدمين', 'group' => 'الإدارة'],
            ['key' => 'permissions.manage', 'label' => 'منح وإلغاء الصلاحيات', 'group' => 'الإدارة'],
            ['key' => 'audit.view', 'label' => 'عرض سجل العمليات', 'group' => 'الإدارة'],
            ['key' => 'products.manage', 'label' => 'إدارة الأصناف والأسعار', 'group' => 'المخزن'],
            ['key' => 'products.view_cost', 'label' => 'عرض رأس المال', 'group' => 'المخزن'],
            ['key' => 'stock.manage', 'label' => 'توريد المخزن', 'group' => 'المخزن'],
            ['key' => 'stock.adjust', 'label' => 'تسوية المخزن', 'group' => 'المخزن'],
            ['key' => 'stock.stocktake', 'label' => 'جرد المخزن', 'group' => 'المخزن'],
            ['key' => 'custody.manage', 'label' => 'إدارة عهدة الفنيين', 'group' => 'المخزن'],
            ['key' => 'custody.sell', 'label' => 'البيع من عهدة الفنيين', 'group' => 'المخزن'],
            ['key' => 'sales.create', 'label' => 'إنشاء المبيعات', 'group' => 'المبيعات'],
            ['key' => 'sales.list', 'label' => 'عرض قائمة المبيعات والمقبوضات', 'group' => 'المبيعات'],
            ['key' => 'sales.discount', 'label' => 'تطبيق تخفيض ضمن السقف', 'group' => 'المبيعات'],
            ['key' => 'sales.discount_override', 'label' => 'تجاوز سقف التخفيض', 'group' => 'المبيعات'],
            ['key' => 'sales.credit', 'label' => 'إنشاء بيع آجل أو تقسيط', 'group' => 'المبيعات'],
            ['key' => 'sales.cancel', 'label' => 'إلغاء فاتورة أو مرتجع', 'group' => 'المبيعات'],
            ['key' => 'customers.manage', 'label' => 'إدارة العملاء وربط العقد', 'group' => 'العملاء'],
            ['key' => 'contracts.correct', 'label' => 'تصحيح رقم العقد', 'group' => 'العملاء'],
            ['key' => 'installments.manage', 'label' => 'إدارة الأقساط والديون', 'group' => 'المبيعات'],
            ['key' => 'complaints.manage', 'label' => 'إدارة الشكاوى', 'group' => 'الصيانة'],
            ['key' => 'work_orders.manage', 'label' => 'إدارة أوامر العمل', 'group' => 'الصيانة'],
            ['key' => 'recharge.manage', 'label' => 'إدارة نقاط الشحن', 'group' => 'نقاط الشحن'],
            ['key' => 'reports.view', 'label' => 'عرض التقارير', 'group' => 'التقارير'],
            ['key' => 'expenses.create', 'label' => 'تسجيل مصروف', 'group' => 'الصندوق'],
            ['key' => 'expenses.view', 'label' => 'عرض المصروفات', 'group' => 'الصندوق'],
            ['key' => 'expenses.cancel', 'label' => 'إلغاء مصروف', 'group' => 'الصندوق'],
        ];

        foreach ($permissions as $permission) {
            Permission::query()->updateOrCreate(
                ['key' => $permission['key']],
                ['label' => $permission['label'], 'group' => $permission['group']],
            );
        }
    }
}
