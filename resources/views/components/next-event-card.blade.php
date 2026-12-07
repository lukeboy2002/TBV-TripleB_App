@props(['event'])

{{-- De eerstvolgende afspraak uit de agenda (met attending_count). --}}
<a href="{{ route('agenda.show', $event) }}" wire:navigate {{ $attributes->class('pool-felt block overflow-hidden rounded-3xl border border-slate-700/80 p-5 shadow-xl hover:border-slate-500') }}>
    <div class="flex min-h-28 items-end justify-between">
        <div>
            <p class="text-xs font-semibold tracking-[.18em] text-cyan-100/80 uppercase">
                {{ $event->date->isToday() ? 'Vandaag' : 'Volgende afspraak' }}
            </p>
            <h2 class="mt-2 text-3xl font-black tracking-tight">{{ $event->title }}</h2>
            @if ($event->description)
                <p class="mt-1 line-clamp-2 text-sm text-slate-200">{{ $event->description }}</p>
            @endif
        </div>
        <div class="mr-1 mb-1 flex h-16 w-16 shrink-0 items-center justify-center rounded-full border border-white/30 bg-gradient-to-br from-white via-slate-300 to-slate-800 shadow-2xl">
            <div class="flex h-8 w-8 items-center justify-center rounded-full bg-white text-lg font-black text-slate-900">8</div>
        </div>
    </div>
    <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-white/20 pt-4 text-sm text-slate-200">
        <span class="flex items-center gap-2">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M16 11a3 3 0 1 0-3-3 3 3 0 0 0 3 3ZM8 11a3 3 0 1 0-3-3 3 3 0 0 0 3 3Zm0 2c-2.7 0-6 1.3-6 3v2h12v-2c0-1.7-3.3-3-6-3Zm8 0c-.4 0-.8 0-1.2.1 1.3.8 2.2 1.8 2.2 2.9v2h5v-2c0-1.7-3.3-3-6-3Z"/></svg>
            {{ $event->attending_count }} {{ $event->attending_count === 1 ? 'komt' : 'komen' }}
        </span>
        <span class="flex items-center gap-2">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
            {{ ucfirst($event->date->translatedFormat('l j F · H:i')) }}
        </span>
    </div>
</a>
