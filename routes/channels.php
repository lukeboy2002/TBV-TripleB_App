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
