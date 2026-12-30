<?php

namespace App\Policies;

use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('products.manage')
            || $user->hasPermission('stock.manage')
            || $user->hasPermission('stock.adjust')
            || $user->hasPermission('stock.stocktake')
            || $user->hasPermission('custody.manage');
    }

    public function manage(User $user): bool
    {
        return $user->hasPermission('products.manage');
    }

    public function viewCost(User $user): bool
    {
        return $user->hasPermission('products.view_cost');
    }

    public function manageStock(User $user): bool
    {
        return $user->hasPermission('stock.manage');
    }

    public function adjustStock(User $user): bool
    {
        return $user->hasPermission('stock.adjust');
    }

    public function stocktake(User $user): bool
    {
        return $user->hasPermission('stock.stocktake');
    }

    public function manageCustody(User $user): bool
    {
        return $user->hasPermission('custody.manage');
    }

    public function sellFromCustody(User $user): bool
    {
        return $user->hasPermission('custody.sell');
    }

    public function viewCustodies(User $user): bool
    {
        return $user->hasPermission('custody.manage')
            || $user->hasPermission('custody.sell');
    }
}
