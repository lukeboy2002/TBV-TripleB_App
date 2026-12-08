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
    public string $loginName = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = true;

    /**
     * Inloggen met dezelfde gebruikersnaam (of hetzelfde e-mailadres) en wachtwoord als op de website.
     */
    public function login(): void
    {
        $this->validate();

        $throttleKey = Str::transliterate(Str::lower($this->loginName).'|'.request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            event(new Lockout(request()));

            throw ValidationException::withMessages([
                'loginName' => 'Te veel pogingen. Probeer het over '.RateLimiter::availableIn($throttleKey).' seconden opnieuw.',
            ]);
        }

        $field = str_contains($this->loginName, '@') ? 'email' : 'username';

        if (! Auth::attempt([$field => trim($this->loginName), 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'loginName' => 'Deze gegevens kloppen niet.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        if (! Auth::user()->canUseApp()) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'loginName' => 'Deze app is alleen voor spelers van TripleB.',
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
            <label for="loginName" class="mb-1 block text-sm font-semibold text-slate-300">Gebruikersnaam of e-mailadres</label>
            <input wire:model="loginName" id="loginName" type="text" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" required autofocus
                   class="w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none">
            @error('loginName') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-semibold text-slate-300">Wachtwoord</label>
            <div x-data="{ visible: false }" class="relative">
                <input wire:model="password" id="password" x-bind:type="visible ? 'text' : 'password'" type="password" autocomplete="current-password" required
                       class="w-full rounded-2xl border border-slate-700 bg-panel2 py-3 pr-12 pl-4 text-slate-100 focus:border-blue focus:outline-none">
                <button type="button" x-on:click="visible = ! visible"
                        x-bind:aria-label="visible ? 'Wachtwoord verbergen' : 'Wachtwoord tonen'" aria-label="Wachtwoord tonen"
                        class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-muted hover:text-slate-200">
                    <svg x-show="! visible" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    <svg x-show="visible" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.7 8.4 2 12 2 12s3.5 7 10 7c1.9 0 3.6-.6 5-1.5M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                </button>
            </div>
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
