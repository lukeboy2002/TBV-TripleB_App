<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Inloggen')] class extends Component
{
    /** Gebruikersnaam of e-mailadres. */
    #[Validate('required|string|max:255')]
    public string $login = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = true;

    /**
     * Inloggen met dezelfde gebruikersnaam (of hetzelfde e-mailadres) en wachtwoord als op de website.
     */
    public function login(): void
    {
        $this->validate();

        $throttleKey = Str::transliterate(Str::lower($this->login).'|'.request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            event(new Lockout(request()));

            throw ValidationException::withMessages([
                'login' => 'Te veel pogingen. Probeer het over '.RateLimiter::availableIn($throttleKey).' seconden opnieuw.',
            ]);
        }

        $field = str_contains($this->login, '@') ? 'email' : 'username';

        if (! Auth::attempt([$field => trim($this->login), 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'login' => 'Deze gegevens kloppen niet.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        if (! Auth::user()->canUseApp()) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'login' => 'Deze app is alleen voor spelers van TripleB.',
            ]);
        }

        session()->regenerate();

        $this->redirectIntended(route('home', absolute: false), navigate: true);
    }
};
?>

<div>
    <div class="mb-8 flex flex-col items-center text-center">
        <x-logo size="h-20 w-20" />
        <h1 class="mt-4 text-3xl font-black tracking-tight">TripleB</h1>
        <p class="text-muted">Billiards with friends</p>
    </div>

    <form wire:submit="login" class="space-y-4 rounded-3xl border border-slate-700 bg-panel p-5">
        <div>
            <label for="login" class="mb-1 block text-sm font-semibold text-slate-300">Gebruikersnaam of e-mailadres</label>
            <input wire:model="login" id="login" type="text" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" required autofocus
                   class="w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none">
            @error('login') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-semibold text-slate-300">Wachtwoord</label>
            <input wire:model="password" id="password" type="password" autocomplete="current-password" required
                   class="w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-slate-100 focus:border-blue focus:outline-none">
            @error('password') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-300">
            <input wire:model="remember" type="checkbox" class="h-4 w-4 rounded border-slate-600 bg-panel2 accent-blue">
            Ingelogd blijven
        </label>

        <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-2xl bg-blue py-4 font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60" wire:loading.attr="disabled">
            <span wire:loading.remove>Inloggen</span>
            <span wire:loading>Bezig…</span>
        </button>

        <p class="text-center text-xs text-muted">Je logt in met je account van de TripleB-website.</p>
    </form>
</div>
