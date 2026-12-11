<?php

use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Spelers')] class extends Component
{
    #[On('echo-private:games,GameUpdated')]
    public function refreshPlayers(): void
    {
        unset($this->players);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function players(): Collection
    {
        return User::query()->players()->with('profile')->withCount(['gamePlayers' => fn ($query) => $query->inCompletedGame()])->orderBy('username')->get();
    }
};
?>

<main class="px-4">
    <h1 class="mb-4 text-2xl font-black tracking-tight">Spelers</h1>

    <div class="grid grid-cols-2 gap-3">
        @foreach ($this->players as $player)
            <a href="{{ route('players.show', $player) }}" wire:navigate wire:key="player-{{ $player->id }}" class="block rounded-3xl border border-slate-700 bg-gradient-to-b from-panel2 to-panel p-4 text-center hover:border-slate-500">
                <x-avatar :user="$player" size="h-16 w-16" class="mx-auto" />
                <p class="mt-2 truncate text-lg font-bold">{{ $player->displayName() }}</p>
                <p class="truncate text-sm text-muted">{{ $player->profile?->city ?? $player->name }}</p>
                <p class="mt-1 text-xs text-slate-400">{{ $player->game_players_count }} {{ $player->game_players_count === 1 ? 'wedstrijd' : 'wedstrijden' }}</p>
            </a>
        @endforeach
    </div>
</main>
