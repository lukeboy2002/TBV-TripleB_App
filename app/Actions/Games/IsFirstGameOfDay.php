<?php

namespace App\Actions\Games;

use App\Models\Game;

/**
 * De beker is voor wie in de eerste wedstrijd van de dag als eerste afvalt (zoals op de website).
 * Een eerdere wedstrijd herkennen we aan een lager id: wedstrijden worden na elkaar aangemaakt.
 */
class IsFirstGameOfDay
{
    public function __invoke(Game $game): bool
    {
        return ! Game::query()
            ->completed()
            ->where('id', '<', $game->id)
            ->whereDate('date', $game->date->toDateString())
            ->exists();
    }
}
