<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Policies\CustomerPolicy;
use App\Policies\ProductPolicy;
use App\Policies\SalePolicy;
use App\Policies\UserPolicy;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $trustedProxies = config('app.trusted_proxies', []);
        TrustProxies::at(is_array($trustedProxies) ? $trustedProxies : []);

        // Proxy trust comes only from the configured trusted_proxies list.

        Paginator::defaultView('pagination');

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);

        Gate::define('view-audit-log', fn (User $user): bool => $user->hasPermission('audit.view'));
    }
}
