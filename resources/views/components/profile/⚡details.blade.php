<?php

use App\Models\Profile;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Profiel, onderdeel Gegevens: gebruikersnaam, naam, e-mail en woonplaats.
 * Zelfde onderdeel en teksten als op de website.
 */
new class extends Component
{
    public string $username = '';

    public string $name = '';

    public string $email = '';

    public string $city = '';

    public function mount(): void
    {
        $user = $this->user();

        $this->username = (string) $user->username;
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->city = (string) $user->profile?->city;
    }

    public function save(): void
    {
        $user = $this->user();

        $this->username = trim($this->username);
        $this->email = trim($this->email);

        $validated = $this->validate([
            'username' => ['required', 'string', 'alpha_dash', 'max:255', Rule::unique('users')->ignore($user->id)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'city' => ['nullable', 'string', 'max:255'],
        ], [], [
            'username' => 'gebruikersnaam',
            'name' => 'naam',
            'email' => 'e-mailadres',
            'city' => 'woonplaats',
        ]);

        $user->forceFill([
            'username' => $validated['username'],
            'name' => $validated['name'],
            'email' => $validated['email'],
        ])->save();

        Profile::updateOrCreate(['user_id' => $user->id], [
            'city' => $validated['city'] ?: null,
        ]);

        $this->dispatch('profile-updated');
        $this->dispatch('saved');
    }

    private function user(): User
    {
        /** @var User */
        return User::query()->with('profile')->findOrFail(auth()->id());
    }
};
?>

@php $inputClass = 'w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none focus:ring-0'; @endphp

<section class="rounded-3xl border border-slate-700 bg-panel/90 p-4">
    <h2 class="font-bold">Gegevens</h2>
    <p class="mb-4 text-xs text-muted">Met je gebruikersnaam of e-mailadres log je in, op de site en in de app.</p>

    <form wire:submit="save" class="space-y-4">
        <div class="grid gap-4">
            <div>
                <label for="profile-username" class="mb-1 block text-sm font-semibold text-slate-300">Gebruikersnaam</label>
                <input wire:model="username" id="profile-username" type="text" autocomplete="username" autocapitalize="none" required class="{{ $inputClass }}">
                @error('username') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="profile-name" class="mb-1 block text-sm font-semibold text-slate-300">Naam</label>
                <input wire:model="name" id="profile-name" type="text" autocomplete="name" required class="{{ $inputClass }}">
                @error('name') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="profile-email" class="mb-1 block text-sm font-semibold text-slate-300">E-mailadres</label>
                <input wire:model="email" id="profile-email" type="email" autocomplete="email" required class="{{ $inputClass }}">
                @error('email') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="profile-city" class="mb-1 block text-sm font-semibold text-slate-300">Woonplaats</label>
                <input wire:model="city" id="profile-city" type="text" autocomplete="address-level2" class="{{ $inputClass }}">
                @error('city') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <p x-data="{ shown: false }" x-on:saved.window="shown = true; setTimeout(() => shown = false, 2000)" x-show="shown" x-cloak x-transition class="text-sm text-green-400">Opgeslagen</p>
            <button type="submit" wire:loading.attr="disabled" class="rounded-2xl bg-blue px-5 py-3 text-sm font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60">Opslaan</button>
        </div>
    </form>
</section>
