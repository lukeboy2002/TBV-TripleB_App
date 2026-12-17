<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return $user->id === $id;
});

Broadcast::channel('games', function (User $user): bool {
    return $user->canUseApp();
});

Broadcast::channel('agenda', function (User $user): bool {
    return $user->canUseApp();
});

Broadcast::channel('chat', function (User $user): bool {
    return $user->canUseApp();
});

/**
 * Wie de app nu open heeft (aanwezigheidskanaal): de chat toont hoeveel en wie.
 *
 * @return array{id: int, name: string}|false
 */
Broadcast::channel('online', function (User $user): array|false {
    return $user->canUseApp() ? ['id' => $user->id, 'name' => $user->displayName()] : false;
});
