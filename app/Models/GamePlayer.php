<?php

namespace App\Models;

use App\Enums\GameStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Een speler in een wedstrijd. position 1 = als eerste afgevallen (wint de beker),
 * de hoogste position is de winnaar. position is null zolang de speler nog in het spel zit.
 *
 * @property int $id
 * @property int $game_id
 * @property int $user_id
 * @property int|null $position
 * @property int $points
 * @property bool $is_winner
 * @property string|null $cup_photo_path
 */
#[Fillable(['game_id', 'user_id', 'position', 'points', 'is_winner', 'cup_photo_path'])]
class GamePlayer extends Model
{
    /**
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Alleen deelnames aan afgeronde wedstrijden tellen mee in statistieken, eventueel van één jaar.
     *
     * @param  Builder<GamePlayer>  $query
     */
    public function scopeInCompletedGame(Builder $query, ?int $year = null): void
    {
        $query->whereHas('game', fn (Builder $query) => $query
            ->where('status', GameStatus::Completed)
            ->when($year, fn (Builder $query, int $year) => $query->whereYear('date', $year)));
    }

    /**
     * Eindplaats in de wedstrijd: 1 = winnaar, laatste plek = beker.
     */
    public function finishingPlace(int $totalPlayers): ?int
    {
        return $this->position === null ? null : $totalPlayers - $this->position + 1;
    }

    public function hasWonCup(): bool
    {
        return $this->position === 1;
    }

    public function cupPhotoUrl(): ?string
    {
        return $this->cup_photo_path ? Storage::disk('tripleb')->url($this->cup_photo_path) : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'points' => 'integer',
            'is_winner' => 'boolean',
        ];
    }
}
