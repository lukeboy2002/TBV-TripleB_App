<?php

namespace App\Models;

use App\Enums\GameStatus;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Eén wedstrijd (set). Spelers vallen één voor één af; de laatste wint.
 *
 * @property int $id
 * @property Carbon $date
 * @property GameStatus $status
 * @property Carbon|null $completed_at
 * @property-read int $game_players_count
 */
#[Fillable(['date', 'status', 'completed_at'])]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory;

    /**
     * @return HasMany<GamePlayer, $this>
     */
    public function gamePlayers(): HasMany
    {
        return $this->hasMany(GamePlayer::class);
    }

    /**
     * @param  Builder<Game>  $query
     */
    public function scopeInProgress(Builder $query): void
    {
        $query->where('status', GameStatus::InProgress);
    }

    /**
     * @param  Builder<Game>  $query
     */
    public function scopeCompleted(Builder $query): void
    {
        $query->where('status', GameStatus::Completed);
    }

    public function isInProgress(): bool
    {
        return $this->status === GameStatus::InProgress;
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'date' => 'datetime',
            'completed_at' => 'datetime',
            'status' => GameStatus::class,
        ];
    }
}
