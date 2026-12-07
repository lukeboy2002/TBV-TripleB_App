<?php

use App\Actions\Games\EliminatePlayer;
use App\Actions\Games\SortRemainingPlayers;
use App\Actions\Games\StartGame;
use App\Actions\Games\UndoLastElimination;
use App\Enums\GameStatus;
use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Laat de spelers in de gegeven volgorde afvallen.
 *
 * @param  array<int, User>  $users
 */
function eliminateInOrder(Game $game, array $users): void
{
    foreach ($users as $user) {
        app(EliminatePlayer::class)($game, $user->id);
    }
}

test('points follow the website scoring: first out gets base minus players plus one, winner gets base plus bonus', function () {
    $users = User::factory()->player()->count(8)->create()->all();
    $game = app(StartGame::class)(array_map(fn (User $user) => $user->id, $users));

    eliminateInOrder($game, array_slice($users, 0, 7));

    $game->refresh()->load('gamePlayers');

    expect($game->status)->toBe(GameStatus::Completed)
        ->and($game->completed_at)->not->toBeNull()
        ->and($game->gamePlayers->sortBy('position')->pluck('points')->all())->toBe([7, 8, 9, 10, 11, 12, 13, 16]);

    $winner = $game->gamePlayers->firstWhere('is_winner', true);
    expect($winner->user_id)->toBe($users[7]->id)
        ->and($winner->position)->toBe(8)
        ->and($game->gamePlayers->firstWhere('position', 1)->user_id)->toBe($users[0]->id);
});

test('a two player game ends after one elimination', function () {
    [$first, $second] = User::factory()->player()->count(2)->create()->all();
    $game = app(StartGame::class)([$first->id, $second->id]);

    app(EliminatePlayer::class)($game, $first->id);

    expect($game->refresh()->status)->toBe(GameStatus::Completed)
        ->and($game->gamePlayers()->where('is_winner', true)->value('user_id'))->toBe($second->id);
});

test('only one game can be in progress at a time', function () {
    $users = User::factory()->player()->count(4)->create();
    app(StartGame::class)($users->take(2)->pluck('id')->all());

    app(StartGame::class)($users->skip(2)->pluck('id')->all());
})->throws(ValidationException::class, 'Er loopt al een wedstrijd.');

test('a game needs at least two players', function () {
    $user = User::factory()->player()->create();

    app(StartGame::class)([$user->id]);
})->throws(ValidationException::class);

test('non players cannot be added to a game', function () {
    $player = User::factory()->player()->create();
    $outsider = User::factory()->create();

    app(StartGame::class)([$player->id, $outsider->id]);
})->throws(ValidationException::class);

test('a player cannot be eliminated twice', function () {
    $users = User::factory()->player()->count(3)->create();
    $game = app(StartGame::class)($users->pluck('id')->all());

    app(EliminatePlayer::class)($game, $users[0]->id);
    app(EliminatePlayer::class)($game, $users[0]->id);
})->throws(ValidationException::class);

test('the last elimination can be undone while the game is running', function () {
    $users = User::factory()->player()->count(3)->create();
    $game = app(StartGame::class)($users->pluck('id')->all());
    app(EliminatePlayer::class)($game, $users[0]->id);

    app(UndoLastElimination::class)($game);

    expect($game->gamePlayers()->whereNotNull('position')->count())->toBe(0)
        ->and($game->gamePlayers()->sum('points'))->toBe(0);
});

test('every change is broadcast so other screens update', function () {
    Event::fake([GameUpdated::class]);
    $users = User::factory()->player()->count(2)->create();

    $game = app(StartGame::class)($users->pluck('id')->all());
    app(EliminatePlayer::class)($game, $users[0]->id);

    Event::assertDispatchedTimes(GameUpdated::class, 2);
    Event::assertDispatched(GameUpdated::class, fn (GameUpdated $event) => $event->gameId === $game->id && $event->completed);
});

test('admins and members may use the app, but only members are players', function () {
    $member = User::factory()->player()->create();
    $admin = User::factory()->player('admin')->create();
    $outsider = User::factory()->create();

    expect($member->canUseApp())->toBeTrue()
        ->and($admin->canUseApp())->toBeTrue()
        ->and($outsider->canUseApp())->toBeFalse()
        ->and(User::query()->players()->pluck('id')->all())->toBe([$member->id]);
});

test('the admin cannot be added to a game', function () {
    $member = User::factory()->player()->create();
    $admin = User::factory()->player('admin')->create();

    app(StartGame::class)([$member->id, $admin->id]);
})->throws(ValidationException::class);

test('players can start a game and eliminate players from the game page', function () {
    [$antoine, $peter, $jan] = User::factory()->player()->count(3)->create()->all();

    $page = Livewire::actingAs($antoine)->test('pages::game')
        ->call('togglePlayer', $antoine->id)
        ->call('togglePlayer', $peter->id)
        ->call('togglePlayer', $jan->id)
        ->call('startGame')
        ->assertHasNoErrors()
        ->assertSee('Tik als je af bent');

    $game = Game::query()->inProgress()->sole();
    expect($game->gamePlayers()->count())->toBe(3);

    $page->call('eliminate', $jan->id)
        ->assertSee('Afgevallen')
        ->call('eliminate', $peter->id)
        ->assertSee('Nieuwe wedstrijd');

    expect($game->refresh()->status)->toBe(GameStatus::Completed);
});

test('the game page refreshes when another screen updates the game', function () {
    $users = User::factory()->player()->count(2)->create();

    $page = Livewire::actingAs($users[0])->test('pages::game')->assertSee('Nieuwe wedstrijd');

    app(StartGame::class)($users->pluck('id')->all());

    $page->call('refreshGame')->assertSee('Tik als je af bent');
});

test('the next game starts with the winner, then the others in reverse elimination order, then new players', function () {
    $users = collect(['dirk', 'bert', 'cees', 'anton'])
        ->map(fn (string $username) => User::factory()->player()->create(['username' => $username]));
    $newcomer = User::factory()->player()->create(['username' => 'aart']);

    $firstGame = app(StartGame::class)($users->pluck('id')->all());
    eliminateInOrder($firstGame, [$users[0], $users[1], $users[2]]);

    $nextGame = app(StartGame::class)([...$users->pluck('id')->all(), $newcomer->id]);
    $order = app(SortRemainingPlayers::class)($nextGame->load('gamePlayers.user'))
        ->map(fn ($gamePlayer) => $gamePlayer->user->username)
        ->all();

    expect($order)->toBe(['anton', 'cees', 'bert', 'dirk', 'aart']);
});

test('the first game of the day is in alphabetical order', function () {
    $users = collect(['dirk', 'bert', 'anton'])
        ->map(fn (string $username) => User::factory()->player()->create(['username' => $username]));

    $game = app(StartGame::class)($users->pluck('id')->all());
    $order = app(SortRemainingPlayers::class)($game->load('gamePlayers.user'))
        ->map(fn ($gamePlayer) => $gamePlayer->user->username)
        ->all();

    expect($order)->toBe(['anton', 'bert', 'dirk']);
});
