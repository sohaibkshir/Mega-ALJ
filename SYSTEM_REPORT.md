# التقرير النهائي لمنظومة مبيعات شركة الإنترنت (ERP / POS)

تم بناء المنظومة كاملة بـ **Laravel 13** (مع قاعدة بيانات SQLite للتطوير والاختبار وواجهات Blade عربية RTL موحدة بدون مكتبات خارجية).

---

## 1. خريطة الوظائف (أين تعمل كل وظيفة)

| الوظيفة / الوحدة | المسار (Route) | المتحكم (Controller) | منطق العمل (Service / Policy) | الواجهة (Blade) | الصلاحية المطلوبة |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **تسجيل الدخول والخروج** | `/login`, `/logout` | `AuthController` | `AuditLogger` | `auth/login.blade.php` | متاح للجميع |
| **الموظفون والصلاحيات** | `/users`, `/users/{user}/permissions` | `UserController` | `PermissionService`, `UserPolicy` | `users/index.blade.php`, `users/permissions.blade.php` | `users.manage`, `permissions.manage` |
| **سجل العمليات** | `/audit-logs` | `AuditLogController` | `AuditLogger`, `Gate::view-audit-log` | `audit/index.blade.php` | `audit.view` |
| **الأصناف والأسعار** | `/products` | `ProductController` | `ProductPolicy` | `products/index.blade.php` | `products.manage`, `products.view_cost` |
| **المخزن والتوريد والتسوية** | `/stock`, `/stock/purchase`, `/stock/adjust` | `StockController` | `StockService`, `ProductPolicy` | `stock/index.blade.php` | `stock.manage`, `stock.adjust` |
| **عهدة الفنيين وإيصال A5** | `/custodies`, `/custodies/{id}/receipt` | `CustodyController` | `StockService`, `ProductPolicy` | `custodies/index.blade.php`, `custodies/receipt.blade.php` | `custody.manage` |
| **العملاء وربط رقم العقد** | `/customers`, `/customers/{id}/bind-contract`, `/customers/{id}/correct-contract` | `CustomerController` | `CustomerService`, `SubscriberLookup`, `CustomerPolicy` | `customers/index.blade.php` | `customers.manage`, `contracts.correct` |
| **نقطة البيع وفاتورة A5** | `/`, `/sales`, `/sales/{id}`, `/sales/{id}/cancel` | `SaleController` | `SaleService`, `StockService`, `SalePolicy` | `sales/pos.blade.php`, `sales/invoice.blade.php` | `sales.create`, `sales.discount`, `sales.credit`, `sales.cancel` |
| **طلبات الموافقة** | `/approvals`, `/sales/{id}/approve` | `SaleController` | `SaleService`, `SalePolicy` | `sales/approvals.blade.php` | `sales.approve` |
| **الأقساط والديون** | `/installments`, `/installments/{id}/pay`, `/credits/{id}/pay` | `InstallmentController` | `InstallmentService` | `installments/index.blade.php` | `installments.manage` |
| **الشكاوى والدعم الفني** | `/complaints`, `/complaints/{id}/resolve`, `/complaints/{id}/escalate` | `ComplaintController` | `MaintenanceService` | `complaints/index.blade.php` | `complaints.manage` |
| **أوامر العمل والصيانة** | `/work-orders`, `/work-orders/{id}/close` | `WorkOrderController` | `MaintenanceService` | `work_orders/index.blade.php` | `work_orders.manage` |
| **نقاط الشحن** | `/recharge`, `/recharge/points`, `/recharge/statements` | `RechargeController` | `RechargeService` | `recharge/index.blade.php` | `recharge.manage` |
| **التقارير** | `/reports` | `ReportController` | `ReportService` | `reports/index.blade.php` | `reports.view` (+ `products.view_cost` للأرباح) |
| **النسخ الاحتياطي المشفر** | أمر `app:backup-db` و `app:backup-verify` | — | `BackupDatabaseCommand`, `RestoreDatabaseTestCommand` | — | سطر الأوامر / Cron |

---

## 2. سيناريوهات العمل داخل المنظومة

### السيناريو 1: البيع الفوري في نقطة البيع (POS)
1. يفتح الموظف `/` ويختار الأصناف والكميات (عدد صحيح لوحدة `قطعة`، وكسور لوحدة `متر`).
2. يحسب النظام الإجمالي حياً على الشاشة بالأعداد الصحيحة (الدرهم = 1/1000 دينار).
3. عند الحفظ، إذا كان التخفيض ضمن سقف الصنف: يُخصم المخزون فورياً داخل `DB::transaction`، وتُسجل الدفعة في `payments`، وتصدر فاتورة `A5` برقم تسلسلي فريد.

### السيناريو 2: التخفيض فوق السقف أو البيع الآجل (موافقة المدير)
1. إذا تجاوز التخفيض سقف الصنف أو كان نوع البيع `آجل`، يُحفظ الطلب بحالة `pending` دون خصم المخزون.
2. يدخل مستخدم آخر يملك صلاحية `sales.approve` (يُمنع منشئ الطلب من الموافقة على طلبه) إلى `/approvals` ويضغط **موافقة**.
3. عند الموافقة يُخصم المخزون وتصدر الفاتورة المرقمة.

### السيناريو 3: التركيب الجديد والتقسيط وربط رقم العقد (MJ)
1. بعد التفاهم والدفع الأولي، يُنشأ العقد في منظومة المشتركين الخارجية (RADIUS).
2. يستعلم الموظف من `/customers` عن رقم العقد `MJ` (قراءة فقط عبر `SubscriberLookup`) ويثبّته للعميل لمرة واحدة.
3. يُصدر الموظف فاتورة تقسيط من `/` مع تفعيل **تركيب جديد** وإدخال الدفعة المقدمة والأقساط اليدوية بحيث يساوي مجموعها إجمالي الفاتورة.
4. تُتابع الأقساط والديون من `/installments`.

### السيناريو 4: الشكاوى، أوامر العمل، وعهدة الفني
1. يُسلم المخزن العهدة للفني من `/custodies` ويطبع إيصال `A5` للتوقيع.
2. يسجل الدعم الفني الشكوى في `/complaints`: إما تُحل عن بعد، أو تُحوّل إلى أمر عمل في `/work-orders`.
3. ينسخ الموظف نص أمر العمل المجهز لقروب الواتساب.
4. بعد ورود تقرير الفني، يغلق الموظف الأمر من `/work-orders` ويحدد الكمية المستهلكة من عهدة الفني فتُخصم تلقائياً.

### السيناريو 5: كشوف نقاط الشحن نهاية الشهر
1. من `/recharge` يُدخل الموظف إجمالي مبيعات نقطة الشحن للشهر يدوياً.
2. يحسب النظام العمولة والصافي المطلوب سداده، ويوفر زر نسخ رسالة المطالبة، ثم تسجيل السداد الكلي أو الجزئي.

### السيناريو 6: النسخ الاحتياطي المشفر والنشر على سيرفر الشركة
1. يُشغّل السيرفر أمر `php artisan app:backup-db` يومياً لضغط قاعدة البيانات وتشفيرها (`AES-256-CBC` + `HMAC-SHA256`) وحفظها في المسار المحدد في `.env` (مثل مجلد مزامن سحابياً).
2. يُتحقق من قابلية الاستعادة دون المساس بالبيانات الحية عبر `php artisan app:backup-verify`.
3. للنشر: ضبط `APP_ENV=production` و `APP_DEBUG=false` ومفاتيح `.env` والوصول عبر `HTTPS` / `VPN`.

---

## 3. ملخص التحقق والاختبارات
- جميع الترحيلات (`migrate`) مطبقة بنجاح.
- جميع الاختبارات (`php artisan test`): **31 اختباراً و 214 تحققاً (assertions)** ناجحة بالكامل.
- تجربة أوامر النسخ الاحتياطي المشفر والتحقق من الاستعادة (`app:backup-db` و `app:backup-verify`) ناجحة.
