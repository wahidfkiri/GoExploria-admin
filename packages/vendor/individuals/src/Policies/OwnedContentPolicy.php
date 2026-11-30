<?php

namespace Vendor\Individuals\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Articles, médias, vidéos et albums : seul le propriétaire (user_id) agit.
 * Utilisé par $this->authorize('update', $item) dans les contrôleurs /app.
 */
class OwnedContentPolicy
{
    private function owns(User $user, Model $item): bool
    {
        return (int) $item->user_id === (int) $user->id;
    }

    public function view(User $user, Model $item): bool
    {
        return $this->owns($user, $item);
    }

    public function update(User $user, Model $item): bool
    {
        return $this->owns($user, $item);
    }

    public function delete(User $user, Model $item): bool
    {
        return $this->owns($user, $item);
    }
}
