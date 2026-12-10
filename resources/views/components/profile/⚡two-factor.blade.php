<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Profiel, onderdeel Tweestapsverificatie (authenticator-app + herstelcodes).
 * Werkt met dezelfde kolommen als Fortify, dus aan op de site = aan in de app en andersom.
 * Zelfde onderdeel en teksten als op de website.
 */
new class extends Component
{
    /** Actie die wacht op je wachtwoord: enable, codes, regenerate of disable. */
    #[Locked]
    public ?string $pendingAction = null;

    public string $password = '';

    public string $code = '';

    #[Locked]
    public bool $showingRecoveryCodes = false;

    public function ask(string $action): void
    {
        if (! in_array($action, ['enable', 'codes', 'regenerate', 'disable'], true)) {
            return;
        }

        $this->pendingAction = $action;
        $this->reset('password');
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->reset('pendingAction', 'password');
        $this->resetErrorBag();
    }

    /**
     * Bevestig met je wachtwoord en voer de gekozen actie uit.
     */
    public function confirmPassword(
        EnableTwoFactorAuthentication $enable,
        DisableTwoFactorAuthentication $disable,
        GenerateNewRecoveryCodes $regenerate,
    ): void {
        $this->resetErrorBag();
        $user = $this->user();

        if (! Hash::check($this->password, $user->password)) {
            throw ValidationException::withMessages(['password' => 'Dit wachtwoord klopt niet.']);
        }

        match ($this->pendingAction) {
            'enable' => $enable($user),
            'disable' => $disable($user),
            'regenerate' => $regenerate($user),
            default => null,
        };

        $this->showingRecoveryCodes = in_array($this->pendingAction, ['codes', 'regenerate'], true);
        $this->reset('pendingAction', 'password', 'code');
    }

    /**
     * Laatste stap van aanzetten: de code uit de authenticator-app.
     */
    public function confirmCode(ConfirmTwoFactorAuthentication $confirm): void
    {
        $this->resetErrorBag();

        try {
            $confirm($this->user(), preg_replace('/\s+/', '', $this->code));
        } catch (ValidationException) {
            throw ValidationException::withMessages(['code' => 'Deze code klopt niet. Probeer de nieuwste code uit je app.']);
        }

        $this->reset('code');
        $this->showingRecoveryCodes = true;
    }

    /**
     * Aanzetten afbreken voordat de code bevestigd is.
     */
    public function stopSetup(DisableTwoFactorAuthentication $disable): void
    {
        $user = $this->user();

        if (! $user->two_factor_confirmed_at) {
            $disable($user);
        }

        $this->reset('code');
    }

    public function hideRecoveryCodes(): void
    {
        $this->showingRecoveryCodes = false;
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user()->fresh();
    }

    public function with(): array
    {
        $user = $this->user();
        $settingUp = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;

        return [
            'enabled' => $user->hasEnabledTwoFactorAuthentication(),
            'settingUp' => $settingUp,
            'qrCode' => $settingUp ? $user->twoFactorQrCodeSvg() : null,
            'setupKey' => $settingUp ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null,
            'recoveryCodes' => $this->showingRecoveryCodes && $user->two_factor_recovery_codes ? $user->recoveryCodes() : [],
        ];
    }
};
?>

@php
    $primary = 'rounded-2xl bg-blue px-5 py-3 text-sm font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60';
    $secondary = 'rounded-2xl border border-slate-700 bg-panel2 px-5 py-3 text-sm font-bold text-slate-200 hover:bg-slate-700';
    $danger = 'rounded-2xl px-5 py-3 text-sm font-bold text-red-400 hover:bg-red-500/10';
@endphp

<section class="rounded-3xl border border-slate-700 bg-panel/90 p-4">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="font-bold">Tweestapsverificatie</h2>
            <p class="text-xs text-muted">Na je wachtwoord vraagt de site en de app ook om een code uit je authenticator-app.</p>
        </div>
        <span @class([
            'shrink-0 rounded-full px-3 py-1 text-xs font-bold',
            'bg-green-500/15 text-green-400' => $enabled,
            'bg-panel2 text-muted' => ! $enabled,
        ])>{{ $enabled ? 'Aan' : 'Uit' }}</span>
    </div>

    <div class="mt-4 space-y-4">
        @if ($pendingAction)
            {{-- Eerst je wachtwoord --}}
            <form wire:submit="confirmPassword" class="space-y-3 rounded-2xl bg-panel2/60 p-4">
                <p class="text-sm text-slate-200">Bevestig eerst met je wachtwoord.</p>
                @include('partials.password-input', ['id' => 'two-factor-password', 'model' => 'password', 'label' => 'Wachtwoord', 'autocomplete' => 'current-password'])
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" wire:click="cancel" class="{{ $secondary }}">Annuleren</button>
                    <button type="submit" class="{{ $primary }}">Doorgaan</button>
                </div>
            </form>
        @elseif ($settingUp)
            {{-- Stap 2: scannen en code invullen --}}
            <div class="space-y-3 rounded-2xl bg-panel2/60 p-4">
                <p class="text-sm text-slate-200">Scan deze QR-code met je authenticator-app (bijvoorbeeld Google Authenticator, Microsoft Authenticator of 1Password). Vul daarna de code in die de app laat zien.</p>
                <div class="inline-block rounded-2xl bg-white p-3">{!! $qrCode !!}</div>
                <p class="text-xs text-muted">Lukt scannen niet? Vul dan deze sleutel in: <span class="font-mono text-slate-200 select-all">{{ $setupKey }}</span></p>
                <form wire:submit="confirmCode" class="space-y-3">
                    <div>
                        <label for="two-factor-code" class="mb-1 block text-sm font-semibold text-slate-300">Code</label>
                        <input wire:model="code" id="two-factor-code" type="text" inputmode="numeric" autocomplete="one-time-code"
                               class="w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 font-mono tracking-widest text-slate-100 focus:border-blue focus:outline-none focus:ring-0">
                        @error('code') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" wire:click="stopSetup" class="{{ $secondary }}">Annuleren</button>
                        <button type="submit" class="{{ $primary }}">Bevestigen</button>
                    </div>
                </form>
            </div>
        @else
            @if ($recoveryCodes)
                <div class="space-y-3 rounded-2xl border border-amber-400/40 bg-amber-400/10 p-4">
                    <p class="text-sm text-slate-100">Bewaar deze herstelcodes op een veilige plek. Ben je je telefoon kwijt, dan kun je met één van deze codes inloggen. Elke code werkt één keer.</p>
                    <div class="grid grid-cols-2 gap-1 font-mono text-sm text-slate-100 select-all">
                        @foreach ($recoveryCodes as $recoveryCode)
                            <span>{{ $recoveryCode }}</span>
                        @endforeach
                    </div>
                    <div class="flex justify-end">
                        <button type="button" wire:click="hideRecoveryCodes" class="{{ $secondary }}">Klaar</button>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap justify-end gap-2">
                @if ($enabled)
                    @unless ($recoveryCodes)
                        <button type="button" wire:click="ask('codes')" class="{{ $secondary }}">Herstelcodes tonen</button>
                    @endunless
                    <button type="button" wire:click="ask('regenerate')" class="{{ $secondary }}">Nieuwe herstelcodes</button>
                    <button type="button" wire:click="ask('disable')" class="{{ $danger }}">Uitzetten</button>
                @else
                    <button type="button" wire:click="ask('enable')" class="{{ $primary }}">Aanzetten</button>
                @endif
            </div>
        @endif
    </div>
</section>
