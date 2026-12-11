<?php

use App\Actions\Games\EliminatePlayer;
use App\Actions\Games\LatestCupWinner;
use App\Actions\Games\StartGame;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

test('after logging in you land on the home page', function () {
    $player = User::factory()->player()->create();

    $this->actingAs($player)->get('/')->assertOk()->assertSeeLivewire('pages::home');
    $this->actingAs($player)->get('/spel')->assertOk()->assertSeeLivewire('pages::game');
});

test('the latest cup winner is the first one out in the first game of the last day', function () {
    [$anton, $bert, $cees] = User::factory()->player()->count(3)->create()->all();

    $firstGame = app(StartGame::class)([$anton->id, $bert->id, $cees->id], Carbon::today()->setTime(20, 0));
    app(EliminatePlayer::class)($firstGame, $bert->id);
    app(EliminatePlayer::class)($firstGame, $cees->id);

    $secondGame = app(StartGame::class)([$anton->id, $bert->id, $cees->id], Carbon::today()->setTime(21, 0));
    app(EliminatePlayer::class)($secondGame, $cees->id);
    app(EliminatePlayer::class)($secondGame, $anton->id);

    expect(app(LatestCupWinner::class)()->user_id)->toBe($bert->id);

    Livewire::actingAs($anton)->test('pages::home')
        ->assertSee('Laatste bekerwinnaar')
        ->assertSee($bert->displayName());
});

test('the home page shows a running game and the standings', function () {
    [$anton, $bert] = User::factory()->player()->count(2)->create()->all();
    $game = app(StartGame::class)([$anton->id, $bert->id]);
    app(EliminatePlayer::class)($game, $bert->id);
    app(StartGame::class)([$anton->id, $bert->id]);

    Livewire::actingAs($bert)->test('pages::home')
        ->assertSee('Er wordt gespeeld')
        ->assertSeeInOrder(['Stand', $anton->displayName(), $bert->displayName()]);
});

test('your own place is shown when you are not in the top five', function () {
    $players = User::factory()->player()->count(7)->create();
    $game = app(StartGame::class)($players->pluck('id')->all());
    foreach ($players->take(6) as $player) {
        app(EliminatePlayer::class)($game, $player->id);
    }

    Livewire::actingAs($players->first())->test('pages::home')
        ->assertSee($players->first()->displayName())
        ->assertDontSee($players[1]->displayName());
});

test('without games or events the home page still works', function () {
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('pages::home')
        ->assertSee('Nog geen wedstrijden gespeeld')
        ->assertSee('Nog geen afspraak gepland');
});
