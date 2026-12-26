<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('sales.create')
            || $user->hasPermission('sales.approve')
            || $user->hasPermission('sales.cancel');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('sales.create');
    }

    public function approve(User $user, Sale $sale): bool
    {
        if (! $user->hasPermission('sales.approve')) {
            return false;
        }

        // Prevent self-approval when sale creator is recorded.
        return ! isset($sale->user_id) || (int) $sale->user_id !== (int) $user->id;
    }

    public function cancel(User $user, Sale $sale): bool
    {
        return $user->hasPermission('sales.cancel') && $sale->status === 'completed';
    }
}
