{{-- Wachtwoordveld met oogje, gelijk aan het inlogscherm. Verwacht: $id, $model, $label, $autocomplete --}}
<div>
    <label for="{{ $id }}" class="mb-1 block text-sm font-semibold text-slate-300">{{ $label }}</label>
    <div x-data="{ visible: false }" class="relative">
        <input wire:model="{{ $model }}" id="{{ $id }}" x-bind:type="visible ? 'text' : 'password'" type="password" autocomplete="{{ $autocomplete }}"
               class="w-full rounded-2xl border border-slate-700 bg-panel2 py-3 pr-12 pl-4 text-slate-100 focus:border-blue focus:outline-none focus:ring-0">
        <button type="button" x-on:click="visible = ! visible"
                x-bind:aria-label="visible ? 'Wachtwoord verbergen' : 'Wachtwoord tonen'" aria-label="Wachtwoord tonen"
                class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-muted hover:text-slate-200">
            <svg x-show="! visible" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg x-show="visible" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.7 8.4 2 12 2 12s3.5 7 10 7c1.9 0 3.6-.6 5-1.5M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
        </button>
    </div>
    @error($model) <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
</div>
