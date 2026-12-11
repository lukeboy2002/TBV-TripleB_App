<?php

use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Stand')] class extends Component
{
    /**
     * Kolommen waarop gesorteerd kan worden, met hun label.
     *
     * @var array<string, string>
     */
    public const SORTABLE_COLUMNS = [
        'total_points' => 'Punten',
        'average_points' => 'Gem.',
        'total_games_won' => 'Gewonnen',
        'total_cups_won' => 'Bekers',
        'total_games_played' => 'Gespeeld',
    ];

    #[Url(as: 'sort')]
    public string $sortBy = 'total_points';

    #[On('echo-private:games,GameUpdated')]
    public function refreshStandings(): void
    {
        unset($this->players);
    }

    public function sort(string $column): void
    {
        if (array_key_exists($column, self::SORTABLE_COLUMNS)) {
            $this->sortBy = $column;
        }
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function players(): Collection
    {
        $sortBy = array_key_exists($this->sortBy, self::SORTABLE_COLUMNS) ? $this->sortBy : 'total_points';

        return User::query()
            ->players()
            ->with('profile')
            ->withGameStats()
            ->orderByDesc($sortBy)
            ->orderBy('username')
            ->get();
    }
};
?>

<main class="px-4">
    <a href="{{ route('home') }}" wire:navigate class="text-sm font-semibold text-blue">‹ Home</a>
    <h1 class="mt-2 mb-4 text-2xl font-black tracking-tight">Stand</h1>

    <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
        @foreach (self::SORTABLE_COLUMNS as $column => $label)
            <button type="button" wire:key="sort-{{ $column }}" wire:click="sort('{{ $column }}')"
                    @class([
                        'shrink-0 rounded-full border px-4 py-2 text-sm font-semibold',
                        'border-blue bg-blue/15 text-blue' => $sortBy === $column,
                        'border-slate-700 bg-panel text-slate-300' => $sortBy !== $column,
                    ])>{{ $label }}</button>
        @endforeach
    </div>

    <section class="rounded-3xl border border-slate-700 bg-panel/90 p-2">
        @foreach ($this->players as $player)
            <a href="{{ route('players.show', $player) }}" wire:navigate wire:key="standing-{{ $player->id }}" class="flex items-center gap-3 border-b border-slate-700/70 px-2 py-3 last:border-0 hover:bg-panel2/50">
                <span @class(['w-6 text-center font-black tabular-nums', 'text-blue' => $loop->iteration <= 3, 'text-muted' => $loop->iteration > 3])>{{ $loop->iteration }}</span>
                <x-avatar :user="$player" size="h-10 w-10" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold">{{ $player->displayName() }}</p>
                    <p class="text-xs text-muted">
                        {{ $player->total_games_played }} gespeeld · {{ $player->total_games_won }} 👑 · {{ $player->total_cups_won }} 🏆
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-xl font-black tabular-nums">{{ (int) $player->total_points }}</p>
                    <p class="text-xs text-muted">gem. {{ number_format((float) $player->average_points, 2, ',', '.') }}</p>
                </div>
            </a>
        @endforeach
    </section>
</main>
