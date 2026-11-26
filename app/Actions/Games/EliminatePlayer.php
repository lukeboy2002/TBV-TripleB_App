<?php

namespace App\Actions\Games;

use App\Enums\GameStatus;
use App\Events\GameUpdated;
use App\Models\Game;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EliminatePlayer
{
    public function __construct(private CalculatePoints $calculatePoints) {}

    /**
     * Een speler valt af. Blijft er daarna één speler over, dan wint die en is de wedstrijd klaar.
     * De wedstrijd wordt gelockt, zodat twee telefoons die tegelijk tikken elkaar niet in de weg zitten.
     *
     * @throws ValidationException
     */
    public function __invoke(Game $game, int $userId): Game
    {
        $completed = DB::transaction(function () use ($game, $userId): bool {
            $game = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $game->isInProgress()) {
                throw ValidationException::withMessages(['game' => 'Deze wedstrijd is al afgelopen.']);
            }

            $gamePlayers = $game->gamePlayers()->get();
            $gamePlayer = $gamePlayers->firstWhere('user_id', $userId);

            if (! $gamePlayer || $gamePlayer->position !== null) {
                throw ValidationException::withMessages(['game' => 'Deze speler zit niet (meer) in het spel.']);
            }

            $totalPlayers = $gamePlayers->count();
            $position = $gamePlayers->whereNotNull('position')->count() + 1;

            $gamePlayer->update([
                'position' => $position,
                'points' => ($this->calculatePoints)($totalPlayers, $position),
                'is_winner' => false,
            ]);

            $remaining = $gamePlayers->whereNull('position')->reject(fn ($player) => $player->is($gamePlayer));

            if ($remaining->count() > 1) {
                return false;
            }

            $remaining->first()?->update([
                'position' => $totalPlayers,
                'points' => ($this->calculatePoints)($totalPlayers, $totalPlayers),
                'is_winner' => true,
            ]);

            $game->update([
                'status' => GameStatus::Completed,
                'completed_at' => now(),
            ]);

            return true;
        });

        GameUpdated::dispatch($game->id, $completed);

        return $game->refresh();
    }
}
