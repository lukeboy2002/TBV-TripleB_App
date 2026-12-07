<?php

namespace App\Actions\Games;

use App\Models\Game;
use App\Models\GamePlayer;

/**
 * De laatste bekerwinnaar: wie als eerste afviel in de eerste wedstrijd van de laatste speeldag.
 */
class LatestCupWinner
{
    public function __invoke(): ?GamePlayer
    {
        $latestGame = Game::query()->completed()->latest('date')->latest('id')->first();

        if (! $latestGame) {
            return null;
        }

        $firstGameOfDay = Game::query()->completed()
            ->whereDate('date', $latestGame->date->toDateString())
            ->orderBy('id')
            ->first();

        return $firstGameOfDay?->gamePlayers()->with('user.profile', 'game')->where('position', 1)->first();
    }
}
