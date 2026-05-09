<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebsiteSetting;

class WebsiteSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function view(User $user, WebsiteSetting $websiteSetting): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, WebsiteSetting $websiteSetting): bool
    {
        return $this->viewAny($user);
    }
}
