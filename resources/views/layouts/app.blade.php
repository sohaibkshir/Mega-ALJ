<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'منظومة المبيعات') — ميقا الجديدة</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('styles')
</head>
<body>
@auth
    <div class="app-shell">
        <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>
        <aside class="sidebar" id="appSidebar" aria-label="القائمة الجانبية">
            <div class="sidebar-brand">
                <img src="{{ asset('images/logo.svg') }}" alt="شعار ميقا الجديدة" width="42" height="42">
                <div>
                    <div class="brand-name">ميقا الجديدة</div>
                    <div class="brand-sub">منظومة المبيعات</div>
                </div>
                <button type="button" class="sidebar-close" id="sidebarClose" aria-label="إغلاق القائمة">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>
            <ul class="nav-list">
                @can('viewAny', \App\Models\Sale::class)
                    <li>
                        <a class="nav-link {{ request()->is('/') ? 'active' : '' }}" href="/">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
                            نقطة البيع
                        </a>
                    </li>
                @endcan
                @if(auth()->user()->hasPermission('sales.list'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('sales.index') ? 'active' : '' }}" href="{{ route('sales.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8"/><path d="M8 17h8"/></svg>
                            المبيعات والمقبوضات
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('sales.approve'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('sales.approvals') ? 'active' : '' }}" href="{{ route('sales.approvals') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 5.5-6"/></svg>
                            طلبات الموافقة
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('installments.manage'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('installments.*') ? 'active' : '' }}" href="{{ route('installments.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20"/></svg>
                            الأقساط والديون
                        </a>
                    </li>
                @endif
                @can('viewAny', \App\Models\Customer::class)
                    <li>
                        <a class="nav-link {{ request()->routeIs('customers.*') ? 'active' : '' }}" href="{{ route('customers.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            العملاء والعقود
                        </a>
                    </li>
                @endcan
                @can('viewAny', \App\Models\Product::class)
                    <li>
                        <a class="nav-link {{ request()->routeIs('products.*') ? 'active' : '' }}" href="{{ route('products.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/></svg>
                            الأصناف والأسعار
                        </a>
                    </li>
                    <li>
                        <a class="nav-link {{ request()->routeIs('stock.*') ? 'active' : '' }}" href="{{ route('stock.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                            المخزن والحركات
                        </a>
                    </li>
                @endcan
                @can('manageCustody', \App\Models\Product::class)
                    <li>
                        <a class="nav-link {{ request()->routeIs('custodies.*') ? 'active' : '' }}" href="{{ route('custodies.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>
                            عهدة الفنيين
                        </a>
                    </li>
                @endcan
                @if(auth()->user()->hasPermission('complaints.manage'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('complaints.*') ? 'active' : '' }}" href="{{ route('complaints.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M13 8H7"/><path d="M16 12H7"/></svg>
                            الشكاوى
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('work_orders.manage'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('work-orders.*') ? 'active' : '' }}" href="{{ route('work-orders.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                            أوامر العمل
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('recharge.manage'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('recharge.*') ? 'active' : '' }}" href="{{ route('recharge.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                            نقاط الشحن
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('expenses.view'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('expenses.*') ? 'active' : '' }}" href="{{ route('expenses.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M8.5 10h6a2 2 0 0 1 0 4h-5a2 2 0 0 0 0 4h6"/></svg>
                            المصروفات
                        </a>
                    </li>
                @elseif(auth()->user()->hasPermission('expenses.create'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('expenses.*') ? 'active' : '' }}" href="{{ route('expenses.create') }}">
                            المصروفات
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('reports.view'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>
                            التقارير
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('users.manage'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg>
                            الموظفون والصلاحيات
                        </a>
                    </li>
                @endif
                @if(auth()->user()->hasPermission('audit.view'))
                    <li>
                        <a class="nav-link {{ request()->routeIs('audit.index') ? 'active' : '' }}" href="{{ route('audit.index') }}">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/><path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/></svg>
                            سجل العمليات
                        </a>
                    </li>
                @endif
            </ul>
            <div class="sidebar-footer">
                <div><strong>{{ auth()->user()->name }}</strong></div>
                <div>{{ auth()->user()->job_title ?? auth()->user()->username }}</div>
                <form method="post" action="{{ route('logout') }}" style="margin-top:10px">
                    @csrf
                    <button type="submit" class="btn btn-block">تسجيل الخروج</button>
                </form>
            </div>
        </aside>
        <div class="main-area">
            <header class="topbar">
                <div class="topbar-start">
                    <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="فتح القائمة" aria-controls="appSidebar" aria-expanded="false">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/></svg>
                    </button>
                    <span class="topbar-chip"><span class="status-dot"></span> متصل — الفرع الرئيسي</span>
                </div>
                <span class="topbar-chip"><span class="num">{{ now()->format('Y/m/d - H:i') }}</span></span>
            </header>
            <main class="main-content">
                @hasSection('breadcrumb')
                    <div class="breadcrumb">@yield('breadcrumb')</div>
                @endif
                @if(session('status'))
                    <div class="alert alert-success" role="status"><strong>تم:</strong> {{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-error" role="alert"><strong>تنبيه:</strong> {{ $errors->first() }}</div>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
    <script>
        (function () {
            const sidebar = document.getElementById('appSidebar');
            const toggle = document.getElementById('sidebarToggle');
            const closeBtn = document.getElementById('sidebarClose');
            const backdrop = document.getElementById('sidebarBackdrop');
            if (!sidebar || !toggle || !backdrop) return;

            const setOpen = (open) => {
                sidebar.classList.toggle('open', open);
                backdrop.classList.toggle('open', open);
                document.body.classList.toggle('sidebar-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            };

            toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('open')));
            closeBtn?.addEventListener('click', () => setOpen(false));
            backdrop.addEventListener('click', () => setOpen(false));
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && sidebar.classList.contains('open')) setOpen(false);
            });
        })();
    </script>
@else
    @yield('content')
@endauth
</body>
</html>
