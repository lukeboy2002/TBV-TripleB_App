<?php

namespace App\Actions\Players;

use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Alle cijfers voor de spelerspagina, over afgeronde wedstrijden (alles, of één jaar).
 */
class PlayerStatistics
{
    private const FORM_GAMES = 10;

    private const RECENT_GAMES = 5;

    /**
     * @return array{
     *     rank: int|null,
     *     players_ranked: int,
     *     played: int,
     *     won: int,
     *     cups: int,
     *     points: int,
     *     average_points: float,
     *     win_percentage: int,
     *     average_place: float|null,
     *     best_place: int|null,
     *     form: Collection<int, array{place: int, players: int, is_winner: bool, is_cup: bool}>,
     *     recent: Collection<int, GamePlayer>,
     *     cup_photos: Collection<int, GamePlayer>,
     * }
     */
    public function __invoke(User $player, ?int $year = null): array
    {
        $standings = User::query()->players()->withGameStats($year)->get()
            ->filter(fn (User $user) => $user->total_games_played > 0)
            ->sortByDesc('total_points')
            ->values();

        $totals = User::query()->whereKey($player->id)->withGameStats($year)->firstOrFail();
        $rankIndex = $standings->search(fn (User $user) => $user->is($player));

        $participations = $player->gamePlayers()
            ->inCompletedGame($year)
            ->with(['game' => fn ($query) => $query->withCount('gamePlayers')])
            ->get()
            ->sortByDesc(fn (GamePlayer $gamePlayer) => [$gamePlayer->game->date, $gamePlayer->game->id])
            ->values();

        $places = $participations->map(
            fn (GamePlayer $gamePlayer) => $gamePlayer->finishingPlace($gamePlayer->game->game_players_count)
        )->filter();

        $played = (int) $totals->total_games_played;

        return [
            'rank' => $rankIndex === false ? null : $rankIndex + 1,
            'players_ranked' => $standings->count(),
            'played' => $played,
            'won' => (int) $totals->total_games_won,
            'cups' => (int) $totals->total_cups_won,
            'points' => (int) $totals->total_points,
            'average_points' => round((float) $totals->average_points, 2),
            'win_percentage' => $played > 0 ? (int) round($totals->total_games_won / $played * 100) : 0,
            'average_place' => $places->isEmpty() ? null : round($places->avg(), 1),
            'best_place' => $places->min(),
            'form' => $participations->take(self::FORM_GAMES)->map(fn (GamePlayer $gamePlayer) => [
                'place' => (int) $gamePlayer->finishingPlace($gamePlayer->game->game_players_count),
                'players' => $gamePlayer->game->game_players_count,
                'is_winner' => $gamePlayer->is_winner,
                'is_cup' => $gamePlayer->hasWonCup(),
            ]),
            'recent' => $participations->take(self::RECENT_GAMES),
            'cup_photos' => $participations->filter(fn (GamePlayer $gamePlayer) => $gamePlayer->cup_photo_path !== null)->values(),
        ];
    }

    /**
     * Jaren waarin deze speler een afgeronde wedstrijd speelde, nieuwste eerst.
     *
     * @return Collection<int, int>
     */
    public function yearsPlayed(User $player): Collection
    {
        return $player->gamePlayers()
            ->inCompletedGame()
            ->with('game:id,date')
            ->get()
            ->map(fn (GamePlayer $gamePlayer) => (int) $gamePlayer->game->date->format('Y'))
            ->unique()
            ->sortDesc()
            ->values();
    }
}
