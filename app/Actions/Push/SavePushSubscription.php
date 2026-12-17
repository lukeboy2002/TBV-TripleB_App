<?php

namespace App\Actions\Push;

use App\Models\User;
use Illuminate\Support\Facades\Validator;

class SavePushSubscription
{
    /**
     * Deze telefoon of browser krijgt voortaan meldingen voor deze speler.
     *
     * @param  array<mixed>  $subscription  Zoals de browser hem geeft: endpoint en keys.p256dh / keys.auth.
     */
    public function __invoke(User $user, array $subscription): void
    {
        $validated = Validator::make($subscription, [
            'endpoint' => ['required', 'url:https', 'max:1024'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ])->validate();

        $user->updatePushSubscription($validated['endpoint'], $validated['keys']['p256dh'], $validated['keys']['auth'], 'aes128gcm');
    }
}
