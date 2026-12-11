<?php

use App\Actions\Games\EliminatePlayer;
use App\Actions\Games\StartGame;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('players can open every page', function (string $routeName) {
    $player = User::factory()->player()->create();

    $this->actingAs($player)->get(route($routeName))->assertOk();
})->with(['home', 'game', 'standings', 'players', 'history']);

test('the standings rank players by points', function () {
    [$winner, $loser] = User::factory()->player()->count(2)->create()->all();
    $game = app(StartGame::class)([$winner->id, $loser->id]);
    app(EliminatePlayer::class)($game, $loser->id);

    Livewire::actingAs($winner)->test('pages::standings')
        ->assertSeeInOrder([$winner->displayName(), $loser->displayName()]);
});

test('the home page shows the next event from the agenda', function () {
    $player = User::factory()->player()->create();
    Event::factory()->create(['title' => 'Biljartavond De Klok', 'user_id' => $player->id]);

    Livewire::actingAs($player)->test('pages::home')->assertSee('Biljartavond De Klok');
});

test('history lists completed games', function () {
    [$first, $second] = User::factory()->player()->count(2)->create()->all();
    $game = app(StartGame::class)([$first->id, $second->id]);
    app(EliminatePlayer::class)($game, $first->id);

    Livewire::actingAs($first)->test('pages::history')
        ->assertSee($first->displayName())
        ->assertSee($second->displayName())
        ->assertDontSee('Nog geen wedstrijden gespeeld.');
});

test('the admin is not listed as a player', function () {
    $admin = User::factory()->player('admin')->create(['username' => 'beheerder']);
    User::factory()->player()->create(['username' => 'albert']);

    foreach (['pages::game', 'pages::standings', 'pages::players'] as $page) {
        Livewire::actingAs($admin)->test($page)->assertSee('Albert')->assertDontSee('Beheerder');
    }
});

test('the event card on the home page updates when the agenda changes', function () {
    $player = User::factory()->player()->create();

    $page = Livewire::actingAs($player)->test('pages::home')->assertDontSee('Kerstbiljart');

    Event::factory()->create(['title' => 'Kerstbiljart']);

    $page->call('refreshNextEvent')->assertSee('Kerstbiljart');
});

test('the players page updates the number of games after a game', function () {
    [$first, $second] = User::factory()->player()->count(2)->create()->all();

    $page = Livewire::actingAs($first)->test('pages::players')->assertSeeText('0 wedstrijden');

    $game = app(StartGame::class)([$first->id, $second->id]);
    app(EliminatePlayer::class)($game, $first->id);

    $page->call('refreshPlayers')->assertSeeText('1 wedstrijd')->assertDontSeeText('0 wedstrijden');
});

test('the team photo from the site is shown on the home page', function () {
    Storage::fake('tripleb');
    $player = User::factory()->player()->create();

    $this->actingAs($player)->get('/')->assertDontSee('Teamfoto');

    Storage::disk('tripleb')->put('assets/members.jpg', 'foto');

    $this->actingAs($player)->get('/')->assertSee('Teamfoto')->assertSee('/storage/assets/members.jpg');
});

test('usernames are shown with a capital letter', function () {
    $player = User::factory()->player()->create(['username' => 'albert']);

    $this->actingAs($player)->get(route('players'))->assertSee('Albert')->assertDontSee('>albert<', false);
});
