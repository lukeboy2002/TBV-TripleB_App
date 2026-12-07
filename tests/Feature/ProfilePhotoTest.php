<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('tripleb');
    Storage::disk('tripleb')->put('members/Antoine.jpg', 'standaardfoto');

    $this->player = User::factory()->player()->create(['username' => 'antoine']);
    $this->player->profile()->create(['image_path' => 'members/Antoine.jpg']);
});

test('the default photo from the site is shown when there is no own photo', function () {
    expect($this->player->avatarUrl())->toEndWith('/storage/members/Antoine.jpg');
});

test('a player can choose an own profile photo', function () {
    Livewire::actingAs($this->player)->test('pages::player', ['player' => $this->player])
        ->set('newPhoto', UploadedFile::fake()->image('ik.jpg', 1200, 900))
        ->assertHasNoErrors()
        ->assertRedirect(route('players.show', $this->player));

    $path = $this->player->refresh()->profile_photo_path;

    expect($path)->toStartWith('profile-photos/')
        ->and($this->player->avatarUrl())->toEndWith('/storage/'.$path)
        ->and($this->player->profile->image_path)->toBe('members/Antoine.jpg');
    Storage::disk('tripleb')->assertExists([$path, 'members/Antoine.jpg']);
    expect(getimagesizefromstring(Storage::disk('tripleb')->get($path))[0])->toBe(800);
});

test('choosing another photo replaces the previous own photo', function () {
    $page = Livewire::actingAs($this->player)->test('pages::player', ['player' => $this->player])
        ->set('newPhoto', UploadedFile::fake()->image('eerste.jpg'));
    $firstPath = $this->player->refresh()->profile_photo_path;

    $page->set('newPhoto', UploadedFile::fake()->image('tweede.jpg'));
    $secondPath = $this->player->refresh()->profile_photo_path;

    expect($secondPath)->not->toBe($firstPath);
    Storage::disk('tripleb')->assertMissing($firstPath);
    Storage::disk('tripleb')->assertExists([$secondPath, 'members/Antoine.jpg']);
});

test('removing the own photo brings back the default photo and keeps it on disk', function () {
    $page = Livewire::actingAs($this->player)->test('pages::player', ['player' => $this->player])
        ->set('newPhoto', UploadedFile::fake()->image('ik.jpg'));
    $ownPath = $this->player->refresh()->profile_photo_path;

    $page->call('removePhoto');

    expect($this->player->refresh()->profile_photo_path)->toBeNull()
        ->and($this->player->avatarUrl())->toEndWith('/storage/members/Antoine.jpg');
    Storage::disk('tripleb')->assertMissing($ownPath);
    Storage::disk('tripleb')->assertExists('members/Antoine.jpg');
});

test('a photo outside the own-photo folder is never deleted', function () {
    $this->player->forceFill(['profile_photo_path' => 'members/Antoine.jpg'])->save();

    Livewire::actingAs($this->player)->test('pages::player', ['player' => $this->player])
        ->call('removePhoto');

    Storage::disk('tripleb')->assertExists('members/Antoine.jpg');
});

test('only the player can change the photo on their own page', function () {
    $other = User::factory()->player()->create();

    Livewire::actingAs($other)->test('pages::player', ['player' => $this->player])
        ->assertDontSee('Foto wijzigen')
        ->call('removePhoto')
        ->assertForbidden();

    Livewire::actingAs($this->player)->test('pages::player', ['player' => $this->player])
        ->assertSee('Foto wijzigen');
});

test('a file that is not a photo is refused', function () {
    Livewire::actingAs($this->player)->test('pages::player', ['player' => $this->player])
        ->set('newPhoto', UploadedFile::fake()->create('notities.pdf', 10, 'application/pdf'))
        ->assertHasErrors('newPhoto');

    expect($this->player->refresh()->profile_photo_path)->toBeNull();
});
