<?php

use App\Actions\Games\EliminatePlayer;
use App\Actions\Games\SaveCupPhoto;
use App\Actions\Games\StartGame;
use App\Actions\Players\PlayerStatistics;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Speelt een wedstrijd uit: de spelers vallen af in de gegeven volgorde, de laatste wint.
 *
 * @param  array<int, User>  $finishOrder  eerst afgevallen … winnaar
 */
function playGame(array $finishOrder, ?Carbon $date = null): Game
{
    $game = app(StartGame::class)(array_map(fn (User $user) => $user->id, $finishOrder), $date);

    foreach (array_slice($finishOrder, 0, -1) as $user) {
        app(EliminatePlayer::class)($game, $user->id);
    }

    return $game->refresh();
}

test('player statistics add up over completed games', function () {
    [$anton, $bert, $cees] = User::factory()->player()->count(3)->create()->all();

    playGame([$cees, $bert, $anton]);
    playGame([$anton, $cees, $bert]);

    $stats = app(PlayerStatistics::class)($anton);

    expect($stats)
        ->played->toBe(2)
        ->won->toBe(1)
        ->cups->toBe(1)
        ->points->toBe(16 + 12)
        ->average_points->toBe(14.0)
        ->win_percentage->toBe(50)
        ->average_place->toBe(2.0)
        ->best_place->toBe(1)
        ->and($stats['form']->pluck('place')->all())->toBe([3, 1])
        ->and($stats['form']->first()['is_cup'])->toBeTrue();
});

test('a game that is still running does not count', function () {
    [$anton, $bert, $cees] = User::factory()->player()->count(3)->create()->all();
    playGame([$cees, $bert, $anton]);

    $running = app(StartGame::class)([$anton->id, $bert->id, $cees->id]);
    app(EliminatePlayer::class)($running, $anton->id);

    expect(app(PlayerStatistics::class)($anton))
        ->played->toBe(1)
        ->points->toBe(16)
        ->cups->toBe(0);
});

test('the rank follows the points in the standings', function () {
    [$anton, $bert, $cees] = User::factory()->player()->count(3)->create()->all();
    playGame([$cees, $bert, $anton]);

    expect(app(PlayerStatistics::class)($anton)['rank'])->toBe(1)
        ->and(app(PlayerStatistics::class)($bert)['rank'])->toBe(2)
        ->and(app(PlayerStatistics::class)($cees)['rank'])->toBe(3)
        ->and(app(PlayerStatistics::class)($cees)['players_ranked'])->toBe(3);
});

test('statistics can be limited to one year', function () {
    [$anton, $bert] = User::factory()->player()->count(2)->create()->all();
    playGame([$bert, $anton], Carbon::create(2025, 6, 1, 20));
    playGame([$anton, $bert], Carbon::create(2026, 6, 1, 20));

    expect(app(PlayerStatistics::class)($anton, 2025))->won->toBe(1)->played->toBe(1)
        ->and(app(PlayerStatistics::class)($anton, 2026))->won->toBe(0)->cups->toBe(1)
        ->and(app(PlayerStatistics::class)->yearsPlayed($anton)->all())->toBe([2026, 2025]);
});

test('the player page shows profile, statistics and cup photos', function () {
    Storage::fake('tripleb');
    [$anton, $bert] = User::factory()->player()->count(2)->create()->all();
    $anton->profile()->create(['city' => 'Utrecht', 'body' => '<p onclick="x()">Speelt al <strong>20 jaar</strong></p>']);
    $game = app(StartGame::class)([$anton->id, $bert->id]);
    app(EliminatePlayer::class)($game, $anton->id);
    app(SaveCupPhoto::class)($game->gamePlayers()->where('user_id', $anton->id)->sole(), UploadedFile::fake()->image('beker.jpg'));

    Livewire::actingAs($bert)->test('pages::player', ['player' => $anton])
        ->assertSee($anton->displayName())
        ->assertSee('Utrecht')
        ->assertSeeHtml('<p>Speelt al <strong>20 jaar</strong></p>')
        ->assertDontSeeHtml('onclick')
        ->assertSeeText('#2 van 2 in de stand')
        ->assertSeeText('Bekerfoto');
});

test('the player page is reachable by username from the lists', function () {
    $player = User::factory()->player()->create(['username' => 'antoine']);

    expect(route('players.show', $player))->toEndWith('/spelers/antoine');

    $this->actingAs($player)->get('/spelers/antoine')->assertOk();
    Livewire::actingAs($player)->test('pages::players')->assertSeeHtml('/spelers/antoine');
    Livewire::actingAs($player)->test('pages::standings')->assertSeeHtml('/spelers/antoine');
});

test('the admin has no player page', function () {
    $member = User::factory()->player()->create();
    User::factory()->player('admin')->create(['username' => 'beheerder']);

    $this->actingAs($member)->get('/spelers/beheerder')->assertNotFound();
});

test('a player without games gets a friendly message', function () {
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('pages::player', ['player' => $player])
        ->assertSee('Nog geen wedstrijden gespeeld');
});
