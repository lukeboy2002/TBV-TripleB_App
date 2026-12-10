<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

/**
 * Profiel, onderdeel Wachtwoord wijzigen. Zelfde onderdeel en teksten als op de website.
 */
new class extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(): void
    {
        $this->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ], [
            'current_password.current_password' => 'Je huidige wachtwoord klopt niet.',
            'password.confirmed' => 'De twee nieuwe wachtwoorden zijn niet gelijk.',
        ], [
            'current_password' => 'huidig wachtwoord',
            'password' => 'nieuw wachtwoord',
        ]);

        /** @var User $user */
        $user = auth()->user();
        $user->forceFill(['password' => Hash::make($this->password)])->save();

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('password-saved');
    }
};
?>

<section class="rounded-3xl border border-slate-700 bg-panel/90 p-4">
    <h2 class="font-bold">Wachtwoord wijzigen</h2>
    <p class="mb-4 text-xs text-muted">Je nieuwe wachtwoord geldt meteen voor de site én de app.</p>

    <form wire:submit="save" class="space-y-4">
        @include('partials.password-input', ['id' => 'current-password', 'model' => 'current_password', 'label' => 'Huidig wachtwoord', 'autocomplete' => 'current-password'])
        <div class="grid gap-4">
            @include('partials.password-input', ['id' => 'new-password', 'model' => 'password', 'label' => 'Nieuw wachtwoord', 'autocomplete' => 'new-password'])
            @include('partials.password-input', ['id' => 'new-password-confirmation', 'model' => 'password_confirmation', 'label' => 'Nieuw wachtwoord (nog een keer)', 'autocomplete' => 'new-password'])
        </div>

        <div class="flex items-center justify-end gap-3">
            <p x-data="{ shown: false }" x-on:password-saved.window="shown = true; setTimeout(() => shown = false, 2000)" x-show="shown" x-cloak x-transition class="text-sm text-green-400">Wachtwoord gewijzigd</p>
            <button type="submit" wire:loading.attr="disabled" class="rounded-2xl bg-blue px-5 py-3 text-sm font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60">Wachtwoord wijzigen</button>
        </div>
    </form>
</section>
