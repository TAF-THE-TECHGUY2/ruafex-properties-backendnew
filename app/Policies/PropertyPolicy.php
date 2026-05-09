<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;

class PropertyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'manager', 'agent', 'clerk', 'read_only']);
    }

    public function view(User $user, Property $property): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'manager', 'agent', 'clerk']);
    }

    public function update(User $user, Property $property): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Property $property): bool
    {
        return $this->create($user);
    }
}
