<?php

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

/**
 * Profiel, onderdeel Meldingen: meldingen op deze telefoon aan of uit, en welke soorten je wilt.
 * Alleen in de app.
 */
new class extends Component
{
    /** @var array<string, bool> */
    public array $preferences = [];

    public function mount(): void
    {
        $user = $this->user();

        foreach (array_keys(User::PUSH_TYPES) as $type) {
            $this->preferences[$type] = $user->wantsPush($type);
        }
    }

    public function updatedPreferences(): void
    {
        $preferences = [];

        foreach (array_keys(User::PUSH_TYPES) as $type) {
            $preferences[$type] = (bool) ($this->preferences[$type] ?? true);
        }

        $this->user()->forceFill(['push_preferences' => $preferences])->save();
        $this->preferences = $preferences;
        $this->dispatch('notifications-saved');
    }

    /**
     * Deze telefoon of browser krijgt voortaan meldingen.
     *
     * @param  array{endpoint?: mixed, keys?: array{p256dh?: mixed, auth?: mixed}}  $subscription
     */
    public function savePushSubscription(array $subscription): void
    {
        $validated = Validator::make($subscription, [
            'endpoint' => ['required', 'url:https', 'max:1024'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ])->validate();

        $this->user()->updatePushSubscription($validated['endpoint'], $validated['keys']['p256dh'], $validated['keys']['auth'], 'aes128gcm');
    }

    public function removePushSubscription(string $endpoint): void
    {
        $this->user()->deletePushSubscription($endpoint);
    }

    private function user(): User
    {
        /** @var User */
        return User::query()->findOrFail(auth()->id());
    }
};
?>

<section class="rounded-3xl border border-slate-700 bg-panel/90 p-4"
         x-data="pushToggle(@js(config('webpush.vapid.public_key')), $wire)">
    <h2 class="font-bold">Meldingen</h2>
    <p class="mb-4 text-xs text-muted">Een melding op je telefoon, ook als de app dicht is. Op de iPhone alleen als de app op je beginscherm staat.</p>

    <button type="button" x-show="supported" x-on:click="toggle()" x-bind:disabled="busy || (blocked && ! enabled)" role="switch" x-bind:aria-checked="enabled"
            class="flex w-full items-center gap-3 rounded-2xl bg-panel2 px-4 py-3 text-left font-semibold disabled:opacity-60">
        <svg class="h-5 w-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9" stroke-linejoin="round"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" stroke-linecap="round"/></svg>
        <span class="flex-1">
            Meldingen op dit toestel
            <span class="block text-xs font-normal text-muted" x-text="blocked && ! enabled ? 'Geblokkeerd in de instellingen van je telefoon of browser' : (enabled ? 'Aan' : 'Uit')"></span>
        </span>
        <span class="relative h-6 w-10 shrink-0 rounded-full transition" x-bind:class="enabled ? 'bg-blue' : 'bg-slate-600'" aria-hidden="true">
            <span class="absolute top-0.5 left-0.5 h-5 w-5 rounded-full bg-white transition" x-bind:class="enabled && 'translate-x-4'"></span>
        </span>
    </button>
    <p x-show="! supported" x-cloak class="rounded-2xl bg-panel2 px-4 py-3 text-sm text-muted">Deze browser kan geen meldingen ontvangen. Op de iPhone: zet de app eerst op je beginscherm en open hem daar.</p>

    <div class="mt-4 space-y-1" x-bind:class="! enabled && 'opacity-60'">
        <p class="mb-2 text-sm font-semibold text-slate-300">Waarvoor wil je een melding?</p>
        @foreach (User::PUSH_TYPES as $type => $pushType)
            <label wire:key="push-type-{{ $type }}" class="flex cursor-pointer items-start gap-3 rounded-2xl px-2 py-2 hover:bg-panel2">
                <input type="checkbox" wire:model.live="preferences.{{ $type }}" class="mt-1 h-5 w-5 shrink-0 rounded border-slate-600 bg-panel2 text-blue focus:ring-0 focus:ring-offset-0">
                <span>
                    <span class="block font-semibold">{{ $pushType['label'] }}</span>
                    <span class="block text-xs text-muted">{{ $pushType['description'] }}</span>
                </span>
            </label>
        @endforeach
    </div>

    <p x-data="{ shown: false }" x-on:notifications-saved.window="shown = true; setTimeout(() => shown = false, 2000)" x-show="shown" x-cloak x-transition class="mt-2 text-right text-sm text-green-400">Opgeslagen</p>
</section>
