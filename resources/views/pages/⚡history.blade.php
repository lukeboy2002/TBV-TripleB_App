<?php

use App\Models\Game;
use Illuminate\Contracts\Pagination\Paginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Historie')] class extends Component
{
    use WithPagination;

    #[On('echo-private:games,GameUpdated')]
    public function refreshGames(): void
    {
        unset($this->games);
    }

    /**
     * @return Paginator<int, Game>
     */
    #[Computed]
    public function games(): Paginator
    {
        return Game::query()
            ->completed()
            ->with('gamePlayers.user.profile')
            ->orderByDesc('date')
            ->orderByDesc('completed_at')
            ->simplePaginate(10);
    }
};
?>

<main class="px-4">
    <h1 class="mb-4 text-2xl font-black tracking-tight">Historie</h1>

    <div class="space-y-4">
        @forelse ($this->games as $game)
            <section wire:key="game-{{ $game->id }}" class="rounded-3xl border border-slate-700 bg-panel/90 p-4">
                <div class="mb-2 flex items-center justify-between text-sm">
                    <h2 class="font-bold">{{ ucfirst($game->date->translatedFormat('l j F Y')) }}</h2>
                    <span class="text-muted">{{ $game->gamePlayers->count() }} spelers</span>
                </div>
                @if ($cupPlayer = $game->gamePlayers->first(fn ($gamePlayer) => $gamePlayer->hasWonCup() && $gamePlayer->cup_photo_path))
                    <figure class="relative mb-3 overflow-hidden rounded-2xl">
                        <img src="{{ $cupPlayer->cupPhotoUrl() }}" alt="Bekerfoto van {{ $cupPlayer->user->displayName() }}" loading="lazy" class="aspect-[4/3] w-full object-cover">
                        <figcaption class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 to-transparent px-3 pt-8 pb-2 text-sm font-bold">🏆 {{ $cupPlayer->user->displayName() }}</figcaption>
                    </figure>
                @endif

                @foreach ($game->gamePlayers->sortByDesc('position') as $gamePlayer)
                    <div wire:key="game-{{ $game->id }}-player-{{ $gamePlayer->id }}" class="flex items-center gap-3 border-b border-slate-700/70 py-2 text-sm last:border-0">
                        <i @class([
                            'h-6 w-1 rounded-full',
                            'bg-blue' => $gamePlayer->is_winner,
                            'bg-amber-400' => $cupPlayer?->is($gamePlayer),
                            'bg-slate-600' => ! $gamePlayer->is_winner && ! $cupPlayer?->is($gamePlayer),
                        ])></i>
                        <span class="flex-1">
                            {{ $gamePlayer->user->displayName() }}
                            @if ($gamePlayer->is_winner) 👑 @endif
                            @if ($cupPlayer?->is($gamePlayer)) 🏆 @endif
                        </span>
                        <b class="tabular-nums">{{ $gamePlayer->points }}</b>
                    </div>
                @endforeach
            </section>
        @empty
            <p class="rounded-3xl border border-slate-700 bg-panel p-6 text-center text-muted">Nog geen wedstrijden gespeeld.</p>
        @endforelse
    </div>

    @if ($this->games->hasPages())
        <div class="mt-4 flex justify-between">
            @if ($this->games->onFirstPage())
                <span></span>
            @else
                <button type="button" wire:click="previousPage" class="rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-sm font-semibold">‹ Nieuwer</button>
            @endif
            @if ($this->games->hasMorePages())
                <button type="button" wire:click="nextPage" class="rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-sm font-semibold">Ouder ›</button>
            @endif
        </div>
    @endif
</main>
