<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

test('the profile page has the same sections as the website', function () {
    $player = User::factory()->player()->create();

    $this->actingAs($player)->get(route('profile'))
        ->assertOk()
        ->assertSeeText(['Mijn profiel', 'Foto wijzigen', 'Gegevens', 'Wachtwoord wijzigen', 'Tweestapsverificatie', 'Passkeys']);
});

test('the avatar in the header leads to the profile, also for the admin', function () {
    $admin = User::factory()->player('admin')->create();

    $this->actingAs($admin)->get(route('home'))->assertSee(route('profile'), false);
    $this->actingAs($admin)->get(route('profile'))->assertOk();
});

test('details can be changed', function () {
    $player = User::factory()->player()->create();
    $player->profile()->create(['body' => '<p>Blijft staan</p>']);

    Livewire::actingAs($player)->test('profile.details')
        ->set('username', ' nieuwe-naam ')
        ->set('name', 'Nieuwe Naam')
        ->set('email', 'nieuw@example.com')
        ->set('city', 'Breda')
        ->call('save')
        ->assertHasNoErrors();

    $player->refresh();
    expect($player->username)->toBe('nieuwe-naam')
        ->and($player->email)->toBe('nieuw@example.com')
        ->and($player->profile->city)->toBe('Breda')
        ->and($player->profile->body)->toBe('<p>Blijft staan</p>');
});

test('a username that is taken is refused', function () {
    $other = User::factory()->player()->create();

    Livewire::actingAs(User::factory()->player()->create())->test('profile.details')
        ->set('username', $other->username)
        ->call('save')
        ->assertHasErrors('username');
});

test('the password can be changed with the current password', function () {
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('profile.password')
        ->set('current_password', 'fout')
        ->set('password', 'nieuw-wachtwoord')
        ->set('password_confirmation', 'nieuw-wachtwoord')
        ->call('save')
        ->assertHasErrors('current_password')
        ->set('current_password', 'password')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('password-saved');

    expect(Hash::check('nieuw-wachtwoord', $player->fresh()->password))->toBeTrue();
});

test('two factor can be turned on with a code from the app and off again', function () {
    $player = User::factory()->player()->create();

    $component = Livewire::actingAs($player)->test('profile.two-factor')
        ->call('ask', 'enable')
        ->set('password', 'fout')
        ->call('confirmPassword')
        ->assertHasErrors('password')
        ->set('password', 'password')
        ->call('confirmPassword')
        ->assertHasNoErrors();

    $player->refresh();
    expect($player->two_factor_secret)->not->toBeNull()
        ->and($player->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $component->set('code', '000000')->call('confirmCode')->assertHasErrors('code');

    $secret = Fortify::currentEncrypter()->decrypt($player->two_factor_secret);
    $component->set('code', app(Google2FA::class)->getCurrentOtp($secret))
        ->call('confirmCode')
        ->assertHasNoErrors()
        ->assertSee($player->fresh()->recoveryCodes()[0]);

    expect($player->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $component->call('ask', 'disable')->set('password', 'password')->call('confirmPassword');

    expect($player->fresh()->two_factor_secret)->toBeNull();
});
