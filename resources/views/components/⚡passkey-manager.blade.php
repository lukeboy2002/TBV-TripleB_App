<?php

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\LaravelPasskeys\Support\Config;

/**
 * Profiel, onderdeel Passkeys: toevoegen en verwijderen. Ze gelden ook voor de website.
 * Zelfde onderdeel en teksten als op de website.
 */
new class extends Component
{
    #[Validate('required|string|max:255', as: 'naam')]
    public string $name = '';

    /**
     * @return Collection<int, Passkey>
     */
    #[Computed]
    public function passkeys(): Collection
    {
        return $this->user()->passkeys()->latest()->get();
    }

    /**
     * Stap 1: controleer de naam en geef de browser de opties om een passkey te maken.
     *
     * @return array<string, mixed>
     */
    public function registerOptions(): array
    {
        $this->validate();

        $options = Config::getAction('generate_passkey_register_options', GeneratePasskeyRegisterOptionsAction::class)
            ->execute($this->user());

        session()->put('passkey-registration-options', $options);

        return json_decode($options, true);
    }

    /**
     * Stap 2: sla de passkey op die de browser gemaakt heeft.
     */
    public function store(string $passkeyJson): void
    {
        $options = session()->pull('passkey-registration-options');

        try {
            Config::getAction('store_passkey', StorePasskeyAction::class)->execute(
                $this->user(),
                $passkeyJson,
                (string) $options,
                request()->getHost(),
                ['name' => $this->name],
            );
        } catch (Throwable) {
            throw ValidationException::withMessages(['name' => 'De passkey kon niet worden opgeslagen. Probeer het opnieuw.']);
        }

        $this->reset('name');
        unset($this->passkeys);
    }

    public function delete(int $passkeyId): void
    {
        $this->user()->passkeys()->whereKey($passkeyId)->delete();
        unset($this->passkeys);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
};
?>

<section x-data="{
        busy: false,
        error: null,
        async add() {
            this.error = null;
            this.busy = true;
            try {
                const optionsJSON = await $wire.registerOptions();
                if (! optionsJSON) { return; }
                const passkey = await window.startRegistration({ optionsJSON });
                await $wire.store(JSON.stringify(passkey));
            } catch (exception) {
                this.error = window.passkeyErrorMessage(exception, 'Passkey maken');
            } finally {
                this.busy = false;
            }
        },
    }" class="rounded-3xl border border-slate-700 bg-panel/90 p-4">
    <h2 class="font-bold">Passkeys</h2>
    <p class="mb-3 text-xs text-muted">Inloggen met je vingerafdruk of gezicht. Een passkey werkt op de site én in de app.</p>

    @forelse ($this->passkeys as $passkey)
        <div wire:key="passkey-{{ $passkey->id }}" class="flex items-center gap-3 border-b border-slate-700/70 py-2.5 text-sm last:border-0">
            <svg class="h-5 w-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 9.2-9.2M17 6l3 3M14 9l2 2"/></svg>
            <span class="min-w-0 flex-1">
                <span class="block truncate font-semibold">{{ $passkey->name }}</span>
                <span class="text-xs text-muted">{{ $passkey->last_used_at ? 'Laatst gebruikt '.$passkey->last_used_at->diffForHumans() : 'Nog niet gebruikt' }}</span>
            </span>
            <button type="button" wire:click="delete({{ $passkey->id }})" wire:confirm="Passkey '{{ $passkey->name }}' verwijderen? Hij werkt dan niet meer op de site en in de app."
                    class="rounded-full px-3 py-1.5 text-sm font-semibold text-red-300 hover:bg-red-500/10">Verwijderen</button>
        </div>
    @empty
        <p class="py-1 text-sm text-slate-300">Je hebt nog geen passkey.</p>
    @endforelse

    <form x-on:submit.prevent="add" class="mt-3 flex gap-2">
        <label for="passkey-name" class="sr-only">Naam van de passkey</label>
        <input wire:model="name" id="passkey-name" type="text" placeholder="Naam, bijv. Mijn iPhone" maxlength="255"
               class="min-w-0 flex-1 rounded-2xl border border-slate-700 bg-panel2 px-4 py-2.5 text-sm text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none focus:ring-0">
        <button type="submit" x-bind:disabled="busy" class="shrink-0 rounded-2xl bg-blue px-4 py-2.5 text-sm font-bold hover:bg-sky-400 disabled:opacity-60">
            <span x-text="busy ? 'Bezig…' : 'Toevoegen'">Toevoegen</span>
        </button>
    </form>
    @error('name') <p class="mt-2 text-sm text-red-400">{{ $message }}</p> @enderror
    <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-400"></p>
</section>
