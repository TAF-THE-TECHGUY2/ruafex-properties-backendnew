<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'manager', 'agent', 'clerk', 'read_only']);
    }

    public function view(User $user, Unit $unit): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'manager', 'agent', 'clerk']);
    }

    public function update(User $user, Unit $unit): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Unit $unit): bool
    {
        return $this->create($user);
    }
}
