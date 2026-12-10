<?php

use App\Models\Profile;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Profiel, onderdeel Gegevens: gebruikersnaam, naam, e-mail, woonplaats en "Over mij".
 * Zelfde onderdeel en teksten als op de website.
 */
new class extends Component
{
    public string $username = '';

    public string $name = '';

    public string $email = '';

    public string $city = '';

    public string $body = '';

    public function mount(): void
    {
        $user = $this->user();

        $this->username = (string) $user->username;
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->city = (string) $user->profile?->city;
        $this->body = (string) $user->profile?->body;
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
            'body' => ['nullable', 'string', 'max:20000'],
        ], [], [
            'username' => 'gebruikersnaam',
            'name' => 'naam',
            'email' => 'e-mailadres',
            'city' => 'woonplaats',
            'body' => 'over mij',
        ]);

        $user->forceFill([
            'username' => $validated['username'],
            'name' => $validated['name'],
            'email' => $validated['email'],
        ])->save();

        Profile::updateOrCreate(['user_id' => $user->id], [
            'city' => $validated['city'] ?: null,
            'body' => $validated['body'] ?: null,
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

        <div x-data="bioEditor($wire.entangle('body'))">
            <p class="mb-1 block text-sm font-semibold text-slate-300">Over mij</p>
            <div class="overflow-hidden rounded-2xl border border-slate-700 bg-panel2 focus-within:border-blue">
                <div class="flex gap-1 border-b border-slate-700 p-1.5" role="toolbar" aria-label="Opmaak">
                    @foreach ([['toggleBold', 'bold', 'B', 'Vet', 'font-black'], ['toggleItalic', 'italic', 'I', 'Cursief', 'italic font-serif'], ['toggleBulletList', 'bulletList', '•', 'Opsomming', 'font-black'], ['toggleOrderedList', 'orderedList', '1.', 'Genummerde lijst', 'font-bold']] as [$command, $mark, $label, $title, $style])
                        <button type="button" x-on:click="run('{{ $command }}')" title="{{ $title }}" aria-label="{{ $title }}"
                                x-bind:class="isActive('{{ $mark }}') ? 'bg-blue/20 text-blue' : 'text-slate-300 hover:bg-slate-700'"
                                class="flex h-9 min-w-9 items-center justify-center rounded-xl px-2 text-sm {{ $style }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div x-ref="editor" wire:ignore></div>
                <p x-show="! ready" class="px-4 py-3 text-sm text-muted">Editor laden…</p>
            </div>
            @error('body') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center justify-end gap-3">
            <p x-data="{ shown: false }" x-on:saved.window="shown = true; setTimeout(() => shown = false, 2000)" x-show="shown" x-cloak x-transition class="text-sm text-green-400">Opgeslagen</p>
            <button type="submit" wire:loading.attr="disabled" class="rounded-2xl bg-blue px-5 py-3 text-sm font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60">Opslaan</button>
        </div>
    </form>
</section>
