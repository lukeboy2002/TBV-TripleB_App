<?php

namespace App\Actions\Games;

use App\Events\GameUpdated;
use App\Models\Game;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class UndoLastElimination
{
    /**
     * Zet de laatst afgevallen speler terug in het spel (voor een mis-tik).
     * Kan alleen zolang de wedstrijd nog loopt. Een bekerfoto van die speler wordt ook verwijderd.
     *
     * @throws ValidationException
     */
    public function __invoke(Game $game): void
    {
        $removedPhotoPath = DB::transaction(function () use ($game): ?string {
            $game = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $game->isInProgress()) {
                throw ValidationException::withMessages(['game' => 'Deze wedstrijd is al afgelopen.']);
            }

            $lastEliminated = $game->gamePlayers()->whereNotNull('position')->orderByDesc('position')->first();

            if (! $lastEliminated) {
                throw ValidationException::withMessages(['game' => 'Er is nog niemand afgevallen.']);
            }

            $photoPath = $lastEliminated->cup_photo_path;

            $lastEliminated->update(['position' => null, 'points' => 0, 'is_winner' => false, 'cup_photo_path' => null]);

            return $photoPath;
        });

        if ($removedPhotoPath) {
            Storage::disk('tripleb')->delete($removedPhotoPath);
        }

        GameUpdated::dispatch($game->id);
    }
}
