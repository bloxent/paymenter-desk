<?php

namespace Paymenter\Extensions\Others\BloxentDesk;

use App\Models\User;

class DeskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxdesk.view');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxdesk.update');
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
