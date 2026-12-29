<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('sales.create')
            || $user->hasPermission('sales.cancel');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('sales.create');
    }

    public function cancel(User $user, Sale $sale): bool
    {
        return $user->hasPermission('sales.cancel') && $sale->status === 'completed';
    }
}
