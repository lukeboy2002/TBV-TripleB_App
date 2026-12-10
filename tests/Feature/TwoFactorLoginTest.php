<?php

use App\Models\User;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/**
 * Speler met tweestapsverificatie aan, opgeslagen zoals Fortify op de website dat doet.
 */
function playerWithTwoFactor(): array
{
    $secret = app(Google2FA::class)->generateSecretKey();
    $player = User::factory()->player()->create();
    $player->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['herstel-1', 'herstel-2'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return [$player, $secret];
}

test('with two factor on, the password alone does not log you in', function () {
    [$player] = playerWithTwoFactor();

    Livewire::test('pages::auth.login')
        ->set('loginName', $player->username)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    expect(session('login.id'))->toBe($player->id);
});

test('the code from the authenticator app logs you in', function () {
    [$player, $secret] = playerWithTwoFactor();
    session(['login.id' => $player->id, 'login.remember' => true]);

    Livewire::test('pages::auth.two-factor')
        ->set('code', '000000')
        ->call('verify')
        ->assertHasErrors('code');

    $this->assertGuest();

    Livewire::test('pages::auth.two-factor')
        ->set('code', app(Google2FA::class)->getCurrentOtp($secret))
        ->call('verify')
        ->assertHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($player);
});

test('a recovery code logs you in once', function () {
    [$player] = playerWithTwoFactor();
    session(['login.id' => $player->id]);

    Livewire::test('pages::auth.two-factor')
        ->call('toggleRecovery')
        ->set('recoveryCode', 'herstel-1')
        ->call('verify')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($player);
    expect($player->fresh()->recoveryCodes())->not->toContain('herstel-1')->toHaveCount(2);
});

test('the code page without a password step goes back to login', function () {
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
});

test('without two factor the password logs you in directly', function () {
    $player = User::factory()->player()->create();

    Livewire::test('pages::auth.login')
        ->set('loginName', $player->username)
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($player);
});
