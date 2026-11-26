<?php

namespace Database\Factories;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => now(),
            'status' => GameStatus::InProgress,
            'completed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => GameStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    /**
     * Voegt de gegeven spelers toe (nog allemaal in het spel).
     *
     * @param  iterable<int, User>  $users
     */
    public function withPlayers(iterable $users): static
    {
        return $this->afterCreating(function (Game $game) use ($users): void {
            foreach ($users as $user) {
                $game->gamePlayers()->create(['user_id' => $user->id]);
            }
        });
    }
}
