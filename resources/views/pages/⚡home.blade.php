<?php

use App\Actions\Games\LatestCupWinner;
use App\Enums\AttendanceStatus;
use App\Models\Event;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Home')] class extends Component
{
    #[On('echo-private:games,GameUpdated')]
    public function refreshGames(): void
    {
        unset($this->currentGame, $this->cupWinner, $this->standings);
    }

    #[On('echo-private:agenda,AgendaUpdated')]
    public function refreshNextEvent(): void
    {
        unset($this->nextEvent);
    }

    #[Computed]
    public function teamPhotoUrl(): ?string
    {
        $disk = Storage::disk('tripleb');

        return $disk->exists('assets/members.jpg') ? $disk->url('assets/members.jpg') : null;
    }

    #[Computed]
    public function currentGame(): ?Game
    {
        return Game::query()->inProgress()->with('gamePlayers')->latest()->first();
    }

    #[Computed]
    public function cupWinner(): ?GamePlayer
    {
        return app(LatestCupWinner::class)();
    }

    #[Computed]
    public function nextEvent(): ?Event
    {
        return Event::query()->upcoming()
            ->withCount(['attendances as attending_count' => fn ($query) => $query->where('status', AttendanceStatus::Attending)])
            ->first();
    }

    /**
     * Alle spelers op volgorde van punten (zoals de Stand), met hun plek.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function standings(): Collection
    {
        return User::query()->players()->with('profile')->withGameStats()
            ->orderByDesc('total_points')->orderBy('username')
            ->get()
            ->filter(fn (User $player) => $player->total_games_played > 0)
            ->values();
    }
};
?>

<main class="space-y-5 px-4">
    @if ($this->teamPhotoUrl)
        <figure class="overflow-hidden rounded-3xl border border-slate-700 shadow-xl">
            <img src="{{ $this->teamPhotoUrl }}" alt="Teamfoto TBV-TripleB" class="w-full object-cover">
        </figure>
    @endif

    @if ($game = $this->currentGame)
        <a href="{{ route('game') }}" wire:navigate class="flex items-center gap-3 rounded-3xl border-2 border-blue bg-blue/15 p-4 hover:bg-blue/25">
            <span class="relative flex h-3 w-3 shrink-0">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue opacity-75"></span>
                <span class="relative inline-flex h-3 w-3 rounded-full bg-blue"></span>
            </span>
            <span class="flex-1">
                <span class="block font-bold">Er wordt gespeeld</span>
                <span class="text-sm text-slate-300">Nog {{ $game->gamePlayers->whereNull('position')->count() }} van {{ $game->gamePlayers->count() }} in het spel</span>
            </span>
            <span class="text-sm font-semibold text-blue">Naar spel ›</span>
        </a>
    @endif

    @if ($this->cupWinner)
        <section>
            <h2 class="mb-2 font-bold">Laatste bekerwinnaar</h2>
            <a href="{{ route('players.show', $this->cupWinner->user) }}" wire:navigate class="block">
                <x-cup-photo :game-player="$this->cupWinner" :can-upload="false" />
            </a>
            <p class="mt-1 text-right text-xs text-muted">{{ ucfirst($this->cupWinner->game->date->translatedFormat('l j F Y')) }}</p>
        </section>
    @endif

    @if ($this->nextEvent)
        <x-next-event-card :event="$this->nextEvent" />
    @else
        <a href="{{ route('agenda.create') }}" wire:navigate class="block rounded-3xl border border-dashed border-slate-600 p-4 text-center text-sm text-slate-300 hover:border-slate-400">
            Nog geen afspraak gepland · <span class="font-semibold text-blue">Plan er een ›</span>
        </a>
    @endif

    <section class="rounded-3xl border border-slate-700 bg-panel/90 p-4">
        <div class="mb-2 flex items-center justify-between">
            <h2 class="font-bold">Stand</h2>
            <a href="{{ route('standings') }}" wire:navigate class="text-sm font-semibold text-blue">Hele stand ›</a>
        </div>

        @php
            $visibleRows = 5;
            $standings = $this->standings;
            $ownIndex = $standings->search(fn (User $player) => $player->id === auth()->id());
            $rows = $standings->take($visibleRows);
            if ($ownIndex !== false && $ownIndex >= $visibleRows) {
                $rows->put($ownIndex, $standings[$ownIndex]);
            }
        @endphp

        @forelse ($rows as $index => $player)
            @if ($index === $ownIndex && $index > $visibleRows)
                <div class="py-1 text-center text-muted">⋯</div>
            @endif
            <a href="{{ route('players.show', $player) }}" wire:navigate wire:key="home-standing-{{ $player->id }}"
               @class(['flex items-center gap-3 border-b border-slate-700/70 py-2.5 text-sm last:border-0', 'rounded-xl bg-blue/10 px-2' => $player->id === auth()->id()])>
                <span @class(['w-6 text-center font-black tabular-nums', 'text-blue' => $index < 3, 'text-muted' => $index >= 3])>{{ $index + 1 }}</span>
                <x-avatar :user="$player" size="h-8 w-8" />
                <span class="flex-1 truncate font-semibold">{{ $player->displayName() }}</span>
                <span class="text-xs text-muted">{{ $player->total_games_played }} gesp.</span>
                <b class="w-14 text-right tabular-nums">{{ $player->total_points }}</b>
            </a>
        @empty
            <p class="py-2 text-sm text-muted">Nog geen wedstrijden gespeeld.</p>
        @endforelse
    </section>
</main>
