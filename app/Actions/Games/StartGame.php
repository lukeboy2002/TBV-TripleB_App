<?php

namespace App\Actions\Games;

use App\Enums\GameStatus;
use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StartGame
{
    /**
     * Start een nieuwe wedstrijd. Er kan maar één wedstrijd tegelijk lopen (ook niet via de website).
     *
     * @param  array<int, int>  $playerIds
     *
     * @throws ValidationException
     */
    public function __invoke(array $playerIds, ?Carbon $date = null): Game
    {
        $playerIds = array_values(array_unique(array_map('intval', $playerIds)));

        if (count($playerIds) < 2) {
            throw ValidationException::withMessages(['selectedPlayers' => 'Kies minimaal twee spelers.']);
        }

        if (User::query()->players()->whereKey($playerIds)->count() !== count($playerIds)) {
            throw ValidationException::withMessages(['selectedPlayers' => 'Een van de gekozen spelers mag niet meedoen.']);
        }

        $game = DB::transaction(function () use ($playerIds, $date): Game {
            if (Game::query()->inProgress()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['selectedPlayers' => 'Er loopt al een wedstrijd.']);
            }

            $game = Game::create([
                'date' => $date ?? now(),
                'status' => GameStatus::InProgress,
            ]);

            $game->gamePlayers()->createMany(
                array_map(fn (int $playerId): array => ['user_id' => $playerId], $playerIds)
            );

            return $game;
        });

        GameUpdated::dispatch($game->id);

        return $game;
    }
}
