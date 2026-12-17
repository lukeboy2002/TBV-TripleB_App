<?php

use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Profiel, onderdeel Gegevens: gebruikersnaam, naam, e-mail, woonplaats en verjaardag.
 * Zelfde onderdeel en teksten als op de website; de verjaardag (dag en maand, zonder jaar) is er alleen in de app.
 */
new class extends Component
{
    public string $username = '';

    public string $name = '';

    public string $email = '';

    public string $city = '';

    public ?int $birthdayDay = null;

    public ?int $birthdayMonth = null;

    public function mount(): void
    {
        $user = $this->user();

        $this->username = (string) $user->username;
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->city = (string) $user->profile?->city;
        $this->birthdayDay = $user->profile?->birthday_day;
        $this->birthdayMonth = $user->profile?->birthday_month;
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
            'birthdayDay' => ['nullable', 'required_with:birthdayMonth', 'integer', 'between:1,31'],
            'birthdayMonth' => ['nullable', 'required_with:birthdayDay', 'integer', 'between:1,12'],
        ], [
            'birthdayDay.required_with' => 'Kies ook de dag.',
            'birthdayMonth.required_with' => 'Kies ook de maand.',
        ], [
            'username' => 'gebruikersnaam',
            'name' => 'naam',
            'email' => 'e-mailadres',
            'city' => 'woonplaats',
            'birthdayDay' => 'dag',
            'birthdayMonth' => 'maand',
        ]);

        // 29 februari mag (schrikkeljaar); 31 april of 30 februari bestaat niet.
        if ($validated['birthdayDay'] !== null && $validated['birthdayDay'] > Carbon::create(2024, $validated['birthdayMonth'])->daysInMonth) {
            throw ValidationException::withMessages(['birthdayDay' => 'Die datum bestaat niet.']);
        }

        $user->forceFill([
            'username' => $validated['username'],
            'name' => $validated['name'],
            'email' => $validated['email'],
        ])->save();

        Profile::updateOrCreate(['user_id' => $user->id], [
            'city' => $validated['city'] ?: null,
            'birthday_day' => $validated['birthdayDay'],
            'birthday_month' => $validated['birthdayMonth'],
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
            <fieldset>
                <legend class="mb-1 block text-sm font-semibold text-slate-300">Verjaardag</legend>
                <div class="grid grid-cols-[5.5rem_1fr] gap-3">
                    <label for="profile-birthday-day" class="sr-only">Dag</label>
                    <select wire:model="birthdayDay" id="profile-birthday-day" class="{{ $inputClass }}">
                        <option value="">Dag</option>
                        @foreach (range(1, 31) as $day)
                            <option value="{{ $day }}">{{ $day }}</option>
                        @endforeach
                    </select>
                    <label for="profile-birthday-month" class="sr-only">Maand</label>
                    <select wire:model="birthdayMonth" id="profile-birthday-month" class="{{ $inputClass }}">
                        <option value="">Maand</option>
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}">{{ Carbon::create(2024, $month)->translatedFormat('F') }}</option>
                        @endforeach
                    </select>
                </div>
                <p class="mt-1 text-xs text-muted">Zonder jaartal. Je verjaardag staat dan in de agenda van de app.</p>
                @error('birthdayDay') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
                @error('birthdayMonth') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </fieldset>
        </div>

        <div class="flex items-center justify-end gap-3">
            <p x-data="{ shown: false }" x-on:saved.window="shown = true; setTimeout(() => shown = false, 2000)" x-show="shown" x-cloak x-transition class="text-sm text-green-400">Opgeslagen</p>
            <button type="submit" wire:loading.attr="disabled" class="rounded-2xl bg-blue px-5 py-3 text-sm font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60">Opslaan</button>
        </div>
    </form>
</section>
