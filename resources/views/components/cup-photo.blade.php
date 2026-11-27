@props(['gamePlayer', 'canUpload' => true])

{{-- Bekerfoto van wie als eerste afviel in de eerste wedstrijd van de dag. --}}
<section {{ $attributes->class('overflow-hidden rounded-3xl border-2 border-amber-400/70 bg-gradient-to-b from-amber-500/20 to-panel') }}>
    @if ($photoUrl = $gamePlayer->cupPhotoUrl())
        <img src="{{ $photoUrl }}" alt="Bekerfoto van {{ $gamePlayer->user->username }}" class="h-48 w-full object-cover">
    @endif

    <div class="flex items-center gap-3 p-4">
        <span class="text-3xl" aria-hidden="true">🏆</span>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold tracking-[.18em] text-amber-200/80 uppercase">Beker</p>
            <p class="truncate text-lg font-black">{{ $gamePlayer->user->username }}</p>
        </div>

        @if ($canUpload)
            <label @class([
                'shrink-0 cursor-pointer rounded-2xl px-4 py-3 text-sm font-bold',
                'bg-amber-400 text-slate-900 shadow-lg shadow-amber-400/20 hover:bg-amber-300' => ! $photoUrl,
                'border border-slate-600 bg-panel2 text-slate-200 hover:bg-slate-700' => $photoUrl,
            ])>
                <span wire:loading.remove wire:target="cupPhoto">{{ $photoUrl ? 'Opnieuw' : '📸 Maak foto' }}</span>
                <span wire:loading wire:target="cupPhoto">Uploaden…</span>
                <input type="file" wire:model="cupPhoto" accept="image/*" capture="environment" class="sr-only">
            </label>
        @endif
    </div>

    @error('cupPhoto') <p class="px-4 pb-4 text-sm text-red-300">{{ $message }}</p> @enderror
</section>
