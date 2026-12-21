<?php

namespace App\Policies;

use App\Models\User;

class CustomerGroupPolicy
{
    public function manage(User $user): bool
    {
        return $user->role === 'bendahara' && $user->hasPermission('users.manage');
    }
}
