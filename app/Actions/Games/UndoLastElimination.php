<?php

namespace App\Actions\Games;

use App\Events\GameUpdated;
use App\Models\Game;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UndoLastElimination
{
    /**
     * Zet de laatst afgevallen speler terug in het spel (voor een mis-tik).
     * Kan alleen zolang de wedstrijd nog loopt.
     *
     * @throws ValidationException
     */
    public function __invoke(Game $game): void
    {
        DB::transaction(function () use ($game): void {
            $game = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $game->isInProgress()) {
                throw ValidationException::withMessages(['game' => 'Deze wedstrijd is al afgelopen.']);
            }

            $lastEliminated = $game->gamePlayers()->whereNotNull('position')->orderByDesc('position')->first();

            if (! $lastEliminated) {
                throw ValidationException::withMessages(['game' => 'Er is nog niemand afgevallen.']);
            }

            $lastEliminated->update(['position' => null, 'points' => 0, 'is_winner' => false]);
        });

        GameUpdated::dispatch($game->id);
    }
}
