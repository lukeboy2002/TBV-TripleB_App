<?php

namespace App\Actions\Games;

use App\Models\Game;
use App\Models\GamePlayer;
use Illuminate\Support\Collection;

/**
 * Speelvolgorde van wie nog in het spel zit, gelijk aan de website:
 * - eerste wedstrijd van de dag (of geen vorige wedstrijd): alfabetisch op gebruikersnaam;
 * - anders eerst wie in de vorige wedstrijd meedeed, op punten van die wedstrijd (hoog naar laag),
 *   daarna de rest alfabetisch.
 */
class SortRemainingPlayers
{
    /**
     * @return Collection<int, GamePlayer>
     */
    public function __invoke(Game $game): Collection
    {
        $remaining = $game->gamePlayers->whereNull('position')->values();

        $alphabetical = fn (Collection $players): Collection => $players
            ->sortBy(fn (GamePlayer $player): string => strtolower($player->user->username), SORT_NATURAL)
            ->values();

        $previousGame = $this->previousGame($game);

        if (! $previousGame) {
            return $alphabetical($remaining);
        }

        $previousPoints = $previousGame->gamePlayers->pluck('points', 'user_id');

        [$playedPrevious, $notPlayedPrevious] = $remaining->partition(
            fn (GamePlayer $player): bool => $previousPoints->has($player->user_id)
        );

        $sortedPlayed = $playedPrevious->sort(function (GamePlayer $a, GamePlayer $b) use ($previousPoints): int {
            return [$previousPoints[$b->user_id], strtolower($a->user->username)]
                <=> [$previousPoints[$a->user_id], strtolower($b->user->username)];
        });

        return $sortedPlayed->concat($alphabetical($notPlayedPrevious))->values();
    }

    /**
     * De vorige afgeronde wedstrijd op dezelfde dag. Geen = eerste wedstrijd van de dag.
     */
    private function previousGame(Game $game): ?Game
    {
        return Game::query()
            ->completed()
            ->whereKeyNot($game->id)
            ->whereDate('date', $game->date->toDateString())
            ->where('completed_at', '<', $game->completed_at ?? now())
            ->with('gamePlayers')
            ->orderByDesc('completed_at')
            ->first();
    }
}
