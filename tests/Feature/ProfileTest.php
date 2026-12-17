<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

test('the profile page has the same sections as the website', function () {
    $player = User::factory()->player()->create();

    $this->actingAs($player)->get(route('profile'))
        ->assertOk()
        ->assertSeeText(['Mijn profiel', 'Foto wijzigen', 'Gegevens', 'Wachtwoord wijzigen', 'Tweestapsverificatie', 'Passkeys', 'Browsersessies', 'Account verwijderen']);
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

test('sessions of the site and the app are listed and others can be logged out', function () {
    config(['session.driver' => 'database']);
    $player = User::factory()->player()->create();
    $other = User::factory()->player()->create();

    DB::table('sessions')->insert([
        ['id' => 'telefoon', 'user_id' => $player->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 'payload' => '', 'last_activity' => now()->subHour()->timestamp],
        ['id' => 'ander', 'user_id' => $other->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->timestamp],
    ]);

    $component = Livewire::actingAs($player)->test('profile.sessions')
        ->assertSee('Safari op iPhone')
        ->call('ask')
        ->set('password', 'fout')
        ->call('logoutOtherSessions')
        ->assertHasErrors('password');

    expect(DB::table('sessions')->where('id', 'telefoon')->exists())->toBeTrue();

    $component->set('password', 'password')->call('logoutOtherSessions')->assertHasNoErrors();

    expect(DB::table('sessions')->where('id', 'telefoon')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'ander')->exists())->toBeTrue();
});

test('an account can be deleted with the password, the default photo stays', function () {
    Storage::fake('tripleb');
    Storage::disk('tripleb')->put('members/jan.jpg', 'x');
    Storage::disk('tripleb')->put('profile-photos/eigen.jpg', 'x');
    $player = User::factory()->player()->create(['profile_photo_path' => 'profile-photos/eigen.jpg']);
    $player->profile()->create(['image_path' => 'members/jan.jpg']);

    Livewire::actingAs($player)->test('profile.delete')
        ->call('ask')
        ->set('password', 'fout')
        ->call('deleteAccount')
        ->assertHasErrors('password');

    expect(User::find($player->id))->not->toBeNull();

    Livewire::actingAs($player)->test('profile.delete')
        ->call('ask')
        ->set('password', 'password')
        ->call('deleteAccount')
        ->assertRedirect(route('login'));

    expect(User::find($player->id))->toBeNull()
        ->and(DB::table('model_has_roles')->where('model_id', $player->id)->exists())->toBeFalse();
    $this->assertGuest();
    Storage::disk('tripleb')->assertMissing('profile-photos/eigen.jpg');
    Storage::disk('tripleb')->assertExists('members/jan.jpg');
});

test('a player can set their birthday without a year, and remove it again', function () {
    $player = User::factory()->player()->create(['username' => 'guus']);
    $component = Livewire::actingAs($player)->test('profile.details')
        ->set('birthdayDay', 29)
        ->set('birthdayMonth', 2)
        ->call('save')
        ->assertHasNoErrors();

    expect($player->fresh()->profile)->birthday_day->toBe(29)->birthday_month->toBe(2);

    $component->set('birthdayDay', '')->set('birthdayMonth', '')->call('save')->assertHasNoErrors();
    expect($player->fresh()->profile)->birthday_day->toBeNull()->birthday_month->toBeNull();
});

test('a birthday needs both day and month, and must exist', function () {
    $player = User::factory()->player()->create(['username' => 'guus']);

    Livewire::actingAs($player)->test('profile.details')
        ->set('birthdayDay', 12)->call('save')->assertHasErrors('birthdayMonth');
    Livewire::actingAs($player)->test('profile.details')
        ->set('birthdayDay', 31)->set('birthdayMonth', 4)->call('save')->assertHasErrors('birthdayDay');
});

test('a player can switch on notifications for this phone and switch them off again', function () {
    $player = User::factory()->player()->create();
    $subscription = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123', 'keys' => ['p256dh' => 'publieke-sleutel', 'auth' => 'geheim']];
    $profile = Livewire::actingAs($player)->test('profile.notifications');

    $profile->call('savePushSubscription', $subscription)->assertHasNoErrors();
    expect($player->pushSubscriptions()->sole())
        ->endpoint->toBe('https://fcm.googleapis.com/fcm/send/abc123')
        ->public_key->toBe('publieke-sleutel')
        ->auth_token->toBe('geheim');

    $profile->call('removePushSubscription', 'https://fcm.googleapis.com/fcm/send/abc123');
    expect($player->pushSubscriptions()->count())->toBe(0);
});

test('a notification subscription needs a secure address and keys', function () {
    Livewire::actingAs(User::factory()->player()->create())->test('profile.notifications')
        ->call('savePushSubscription', ['endpoint' => 'http://example.com/push', 'keys' => []])
        ->assertHasErrors(['endpoint', 'keys.p256dh', 'keys.auth']);
});

test('a player chooses which notifications they want, with everything on by default', function () {
    $player = User::factory()->player()->create();

    $profile = Livewire::actingAs($player)->test('profile.notifications')
        ->assertSet('preferences', ['chat' => true, 'mentions' => true, 'birthdays' => true])
        ->set('preferences.chat', false);

    expect($player->fresh()->wantsPush('chat'))->toBeFalse()
        ->and($player->fresh()->wantsPush('birthdays'))->toBeTrue();
});

test('the question to switch on notifications can save this phone', function () {
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('push-prompt')
        ->assertSee('Meldingen aanzetten?')
        ->call('savePushSubscription', ['endpoint' => 'https://push.example.com/1', 'keys' => ['p256dh' => 'sleutel', 'auth' => 'geheim']])
        ->assertHasNoErrors();

    expect($player->pushSubscriptions()->count())->toBe(1);
});
