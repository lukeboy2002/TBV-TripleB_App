<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tweede stap van inloggen: de code uit de authenticator-app of een herstelcode.
 * Zelfde stap en teksten als op de website.
 */
new #[Layout('layouts::guest')] #[Title('Inloggen')] class extends Component
{
    public string $code = '';

    public string $recoveryCode = '';

    public bool $recovery = false;

    public function mount(): void
    {
        if (! $this->challengedUser()) {
            $this->redirectRoute('login', navigate: true);
        }
    }

    public function toggleRecovery(): void
    {
        $this->recovery = ! $this->recovery;
        $this->reset('code', 'recoveryCode');
        $this->resetErrorBag();
    }

    public function verify(TwoFactorAuthenticationProvider $provider): void
    {
        $user = $this->challengedUser();

        if (! $user) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        $field = $this->recovery ? 'recoveryCode' : 'code';
        $throttleKey = 'two-factor|'.$user->getKey();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                $field => 'Te veel pogingen. Probeer het over '.RateLimiter::availableIn($throttleKey).' seconden opnieuw.',
            ]);
        }

        if (! $this->recovery && $this->validCode($user, $provider)) {
            // Geldig.
        } elseif ($this->recovery && ($recoveryCode = $this->validRecoveryCode($user))) {
            $user->replaceRecoveryCode($recoveryCode);
        } else {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                $field => $this->recovery ? 'Deze herstelcode klopt niet.' : 'Deze code klopt niet. Probeer de nieuwste code uit je app.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        Auth::guard('web')->login($user, (bool) session()->pull('login.remember', false));
        session()->forget('login.id');
        session()->regenerate();

        $this->redirectIntended(route('home', absolute: false), navigate: true);
    }

    private function validCode(User $user, TwoFactorAuthenticationProvider $provider): bool
    {
        $code = preg_replace('/\s+/', '', $this->code);

        return $code !== ''
            && $provider->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);
    }

    private function validRecoveryCode(User $user): ?string
    {
        $given = trim($this->recoveryCode);

        return collect($user->recoveryCodes())->first(fn (string $code): bool => $given !== '' && hash_equals($code, $given));
    }

    private function challengedUser(): ?User
    {
        $id = session('login.id');
        $user = $id ? User::query()->find($id) : null;

        return $user?->hasEnabledTwoFactorAuthentication() && $user->canUseApp() ? $user : null;
    }
};
?>

<div>
    <div class="mb-8 flex flex-col items-center text-center">
        <x-logo size="h-20 w-20" />
        <h1 class="mt-4 text-3xl font-black tracking-tight">TripleB</h1>
        <p class="text-muted">Billiards with friends</p>
    </div>

    <form wire:submit="verify" class="space-y-4 rounded-3xl border border-slate-700 bg-panel p-5">
        <div>
            <h2 class="font-bold">Tweestapsverificatie</h2>
            <p class="text-sm text-muted">
                @if ($recovery)
                    Vul één van je herstelcodes in.
                @else
                    Vul de code in die je authenticator-app nu laat zien.
                @endif
            </p>
        </div>

        @if ($recovery)
            <div>
                <label for="recoveryCode" class="mb-1 block text-sm font-semibold text-slate-300">Herstelcode</label>
                <input wire:model="recoveryCode" id="recoveryCode" type="text" autocomplete="one-time-code" autocapitalize="none" autocorrect="off" spellcheck="false" autofocus
                       class="w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 font-mono text-slate-100 focus:border-blue focus:outline-none">
                @error('recoveryCode') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
        @else
            <div>
                <label for="code" class="mb-1 block text-sm font-semibold text-slate-300">Code</label>
                <input wire:model="code" id="code" type="text" inputmode="numeric" autocomplete="one-time-code" autofocus
                       class="w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 font-mono tracking-widest text-slate-100 focus:border-blue focus:outline-none">
                @error('code') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
        @endif

        <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-2xl bg-blue py-4 font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="verify">Inloggen</span>
            <span wire:loading wire:target="verify">Bezig…</span>
        </button>

        <div class="flex items-center justify-between text-sm">
            <a href="{{ route('login') }}" wire:navigate class="font-semibold text-muted hover:text-slate-200">‹ Terug</a>
            <button type="button" wire:click="toggleRecovery" class="font-semibold text-blue">
                {{ $recovery ? 'Code uit de app gebruiken' : 'Herstelcode gebruiken' }}
            </button>
        </div>
    </form>
</div>
