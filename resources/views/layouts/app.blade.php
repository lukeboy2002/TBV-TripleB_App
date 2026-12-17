<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-ink">
<head>
    @include('layouts.head')
</head>
<body class="min-h-screen font-sans text-slate-100 antialiased" data-online-channel>
<div class="mx-auto min-h-screen max-w-md bg-ink pb-28">
    <header class="flex items-center justify-between px-5 pt-7 pb-5">
        <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-3">
            <x-logo/>
            <div class="text-xl font-extrabold tracking-tight">
                TBV-TripleB
            </div>
        </a>

        <div class="flex items-center gap-2">
            <a href="{{ route('profile') }}" wire:navigate aria-label="Mijn profiel" title="Mijn profiel">
                <x-avatar :user="auth()->user()" size="h-11 w-11" class="border border-slate-700"/>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" aria-label="Uitloggen" title="Uitloggen"
                        class="rounded-2xl bg-panel2 p-3 text-slate-300 hover:bg-slate-700">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M15 17l5-5-5-5M20 12H9M12 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7" stroke-linecap="round"
                              stroke-linejoin="round"/>
                    </svg>
                </button>
            </form>
        </div>
    </header>

    <livewire:push-prompt/>

    {{ $slot }}

    <nav x-data="{ more: false }" x-on:keydown.escape.window="more = false"
        class="fixed bottom-0 left-1/2 z-20 w-full max-w-md -translate-x-1/2 border-t border-slate-700 bg-ink/95 px-3 pt-3 pb-[max(1.25rem,env(safe-area-inset-bottom))] backdrop-blur">
        <div class="grid grid-cols-5 items-end">
            @php
                $tabs = [
                    ['route' => 'home', 'label' => 'Home', 'icon' => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3Z"/>', 'fill' => true],
                    ['route' => 'agenda.index', 'active' => 'agenda.*', 'label' => 'Agenda', 'icon' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>', 'fill' => false],
                    ['route' => 'game', 'label' => 'Spel', 'primary' => true],
                    ['route' => 'players', 'label' => 'Spelers', 'icon' => '<circle cx="9" cy="7" r="4"/><circle cx="17" cy="8" r="3"/><path d="M1 21v-2c0-4 4-6 8-6s8 2 8 6v2Zm15-7c4 0 7 2 7 5v2h-4v-2c0-2-1-4-3-5Z"/>', 'fill' => true],
                    ['more' => true, 'route' => 'more', 'active' => ['chat', 'history'], 'label' => 'Meer'],
                ];
                $moreItems = [
                    ['route' => 'chat', 'label' => 'Chat', 'icon' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.6A8 8 0 1 1 21 12Z" stroke-linejoin="round"/>'],
                    ['route' => 'history', 'label' => 'Historie', 'icon' => '<path d="M8 21h8M12 17v4M7 4h10l2 8a7 7 0 0 1-14 0l2-8Z"/><path d="M5 7H2v3a4 4 0 0 0 4 4M19 7h3v3a4 4 0 0 1-4 4"/>'],
                ];
            @endphp

            @foreach ($tabs as $tab)
                @php($isActive = request()->routeIs(...(array) ($tab['active'] ?? $tab['route'])))
                @if ($tab['more'] ?? false)
                    {{-- Meer: opent een menu met de chat en de historie --}}
                    <button type="button" x-on:click="more = ! more" x-bind:aria-expanded="more" aria-controls="more-menu"
                        @class(['flex flex-col items-center gap-1 text-xs', 'text-blue' => $isActive, 'text-muted hover:text-slate-200' => ! $isActive])
                        x-bind:class="more && 'text-blue!'">
                        <span class="relative">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/>
                            </svg>
                            <livewire:chat-badge/>
                        </span>
                        <span>{{ $tab['label'] }}</span>
                    </button>
                @elseif ($tab['primary'] ?? false)
                    {{-- Spel: grote knop in het midden --}}
                    <a href="{{ route($tab['route']) }}" wire:navigate wire:key="tab-{{ $tab['route'] }}"
                       class="flex flex-col items-center gap-1 text-xs font-semibold {{ $isActive ? 'text-blue' : 'text-slate-200' }}">
                        <span @class([
                            '-mt-9 flex h-16 w-16 items-center justify-center rounded-full border-4 border-ink shadow-xl transition active:scale-95',
                            'bg-blue shadow-blue/40' => $isActive,
                            'bg-gradient-to-br from-white via-slate-300 to-slate-700 shadow-black/40' => ! $isActive,
                        ])>
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white text-lg font-black text-slate-900">8</span>
                        </span>
                        <span>{{ $tab['label'] }}</span>
                    </a>
                @else
                    <a href="{{ route($tab['route']) }}" wire:navigate wire:key="tab-{{ $tab['route'] }}"
                        @class(['flex flex-col items-center gap-1 text-xs', 'text-blue' => $isActive, 'text-muted hover:text-slate-200' => ! $isActive])>
                            <span class="relative">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" @if ($tab['fill']) fill="currentColor"
                                     @else fill="none" stroke="currentColor" stroke-width="2"
                                     @endif aria-hidden="true">{!! $tab['icon'] !!}</svg>
                                @if ($tab['route'] === 'agenda.index')
                                    <livewire:agenda-badge/>
                                @endif
                                @if ($tab['route'] === 'players')
                                    {{-- Hoeveel spelers de app nu open hebben --}}
                                    <span x-data="{ online: window.onlinePeople ?? [] }" x-on:online-changed.window="online = $event.detail"
                                          x-show="online.length" x-cloak class="pointer-events-none absolute -top-1.5 -right-2.5">
                                        <span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-emerald-500 px-1 text-[11px] leading-none font-bold text-white ring-2 ring-ink"
                                              x-text="online.length > 9 ? '9+' : online.length" x-bind:aria-label="online.length + ' online'"></span>
                                    </span>
                                @endif
                            </span>
                        <span>{{ $tab['label'] }}</span>
                    </a>
                @endif
            @endforeach
        </div>

        <div id="more-menu" x-show="more" x-cloak x-transition.opacity x-on:click.outside="more = false"
             class="absolute right-3 bottom-full mb-3 w-56 overflow-hidden rounded-2xl border border-slate-700 bg-panel shadow-2xl">
            @foreach ($moreItems as $item)
                @php($isActive = request()->routeIs($item['route']))
                <a href="{{ route($item['route']) }}" wire:navigate x-on:click="more = false"
                   @class(['flex items-center gap-3 px-4 py-3.5 font-semibold hover:bg-panel2', 'text-blue' => $isActive, 'text-slate-100' => ! $isActive, 'border-t border-slate-700' => ! $loop->first])>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">{!! $item['icon'] !!}</svg>
                    <span class="flex-1">{{ $item['label'] }}</span>
                    @if ($item['route'] === 'chat')
                        <livewire:chat-badge inline/>
                    @endif
                </a>
            @endforeach
        </div>
    </nav>
</div>
</body>
</html>
