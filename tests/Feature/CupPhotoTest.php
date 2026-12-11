<?php

use App\Actions\Games\EliminatePlayer;
use App\Actions\Games\SaveCupPhoto;
use App\Actions\Games\StartGame;
use App\Actions\Games\UndoLastElimination;
use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('tripleb');
});

/**
 * Start een wedstrijd met drie spelers en laat de eerste afvallen.
 *
 * @return array{0: Game, 1: array<int, User>}
 */
function gameWithCupWinner(): array
{
    $users = User::factory()->player()->count(3)->create()->all();
    $game = app(StartGame::class)(array_map(fn (User $user) => $user->id, $users));
    app(EliminatePlayer::class)($game, $users[0]->id);

    return [$game, $users];
}

test('the cup photo can be taken right after the first player is out', function () {
    [$game, $users] = gameWithCupWinner();

    Livewire::actingAs($users[1])->test('pages::game')
        ->assertSee('Maak foto')
        ->set('cupPhoto', UploadedFile::fake()->image('beker.jpg', 3000, 2000))
        ->assertHasNoErrors()
        ->assertSee('Bekerfoto van')
        ->assertDontSee('Maak foto');

    $cupPlayer = $game->gamePlayers()->where('position', 1)->sole();
    expect($cupPlayer->cup_photo_path)->toStartWith('cup-photos/');
    Storage::disk('tripleb')->assertExists($cupPlayer->cup_photo_path);

    [$width, $height] = getimagesizefromstring(Storage::disk('tripleb')->get($cupPlayer->cup_photo_path));
    expect(max($width, $height))->toBe(1600);
});

test('no cup photo is asked before anyone is out', function () {
    $users = User::factory()->player()->count(3)->create();
    app(StartGame::class)($users->pluck('id')->all());

    Livewire::actingAs($users[0])->test('pages::game')->assertDontSee('Maak foto');
});

test('only the first game of the day has a cup', function () {
    [$firstGame, $users] = gameWithCupWinner();
    app(EliminatePlayer::class)($firstGame, $users[1]->id);

    $secondGame = app(StartGame::class)(array_map(fn (User $user) => $user->id, $users));
    app(EliminatePlayer::class)($secondGame, $users[2]->id);

    Livewire::actingAs($users[0])->test('pages::game')
        ->assertDontSee('Maak foto')
        ->set('cupPhoto', UploadedFile::fake()->image('beker.jpg'))
        ->assertHasErrors('cupPhoto');
});

test('once taken the cup photo cannot be changed', function () {
    [$game, $users] = gameWithCupWinner();
    $cupPlayer = $game->gamePlayers()->where('position', 1)->sole();

    app(SaveCupPhoto::class)($cupPlayer, UploadedFile::fake()->image('eerste.jpg'));
    $firstPath = $cupPlayer->refresh()->cup_photo_path;

    expect(fn () => app(SaveCupPhoto::class)($cupPlayer, UploadedFile::fake()->image('tweede.jpg')))
        ->toThrow(ValidationException::class);
    expect($cupPlayer->refresh()->cup_photo_path)->toBe($firstPath);
    Storage::disk('tripleb')->assertExists($firstPath);

    Livewire::actingAs($users[1])->test('pages::game')
        ->assertDontSee('Maak foto')
        ->assertDontSee('Opnieuw');
});

test('undoing the first elimination removes the cup photo', function () {
    [$game] = gameWithCupWinner();
    $cupPlayer = $game->gamePlayers()->where('position', 1)->sole();
    app(SaveCupPhoto::class)($cupPlayer, UploadedFile::fake()->image('beker.jpg'));
    $path = $cupPlayer->refresh()->cup_photo_path;

    app(UndoLastElimination::class)($game);

    expect($cupPlayer->refresh()->cup_photo_path)->toBeNull();
    Storage::disk('tripleb')->assertMissing($path);
});

test('only the cup winner can get a cup photo', function () {
    [$game] = gameWithCupWinner();
    $stillPlaying = $game->gamePlayers()->whereNull('position')->first();

    app(SaveCupPhoto::class)($stillPlaying, UploadedFile::fake()->image('beker.jpg'));
})->throws(ValidationException::class);

test('a non image is rejected', function () {
    [, $users] = gameWithCupWinner();

    Livewire::actingAs($users[1])->test('pages::game')
        ->set('cupPhoto', UploadedFile::fake()->create('notities.pdf', 10, 'application/pdf'))
        ->assertHasErrors('cupPhoto');
});

test('saving the photo updates the other screens', function () {
    [$game] = gameWithCupWinner();
    Event::fake([GameUpdated::class]);

    app(SaveCupPhoto::class)($game->gamePlayers()->where('position', 1)->sole(), UploadedFile::fake()->image('beker.jpg'));

    Event::assertDispatched(GameUpdated::class, fn (GameUpdated $event) => $event->gameId === $game->id);
});

test('history shows the cup photo', function () {
    [$game, $users] = gameWithCupWinner();
    app(SaveCupPhoto::class)($game->gamePlayers()->where('position', 1)->sole(), UploadedFile::fake()->image('beker.jpg'));
    app(EliminatePlayer::class)($game, $users[1]->id);

    Livewire::actingAs($users[0])->test('pages::history')->assertSee('Bekerfoto van '.$users[0]->displayName());
});

test('after a finished game the cup photo can still be taken until there is one', function () {
    [$anton, $bert] = User::factory()->player()->count(2)->create()->all();
    $game = app(StartGame::class)([$anton->id, $bert->id]);
    app(EliminatePlayer::class)($game, $anton->id);

    Livewire::actingAs($bert)->test('pages::game')
        ->assertSee('Maak foto')
        ->set('cupPhoto', UploadedFile::fake()->image('beker.jpg'))
        ->assertHasNoErrors()
        ->assertDontSee('Maak foto')
        ->assertDontSee('Laatste uitslag');

    expect($game->gamePlayers()->where('user_id', $anton->id)->sole()->cup_photo_path)->not->toBeNull();
});
