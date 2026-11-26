<?php

namespace App\Actions\Games;

/**
 * Puntentelling, gelijk aan die van de website:
 * bij N spelers krijgt wie als eerste afvalt (base_max - N + 1) punten, de volgende één meer,
 * en de winnaar krijgt base_max + winner_bonus. Met 14 en 2 bij 8 spelers: 7, 8 … 13 en 16.
 */
class CalculatePoints
{
    public function __invoke(int $totalPlayers, int $position): int
    {
        $baseMaxPoints = (int) config('tripleb.scoring.base_max_points');

        if ($position >= $totalPlayers) {
            return $baseMaxPoints + (int) config('tripleb.scoring.winner_bonus');
        }

        return max(0, $baseMaxPoints - $totalPlayers + $position);
    }
}
