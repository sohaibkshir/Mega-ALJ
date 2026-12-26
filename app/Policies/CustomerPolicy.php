<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('customers.manage')
            || $user->hasPermission('sales.create')
            || $user->hasPermission('contracts.correct');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('customers.manage') || $user->hasPermission('sales.create');
    }

    public function bindContract(User $user, Customer $customer): bool
    {
        return $customer->contract_no === null
            && ($user->hasPermission('customers.manage') || $user->hasPermission('sales.create'));
    }

    public function correctContract(User $user, Customer $customer): bool
    {
        return $customer->contract_no !== null && $user->hasPermission('contracts.correct');
    }
}
