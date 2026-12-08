<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Models\Passkey;

/**
 * Een passkey in de database zonder echte sleutelgegevens (die zijn alleen nodig bij het controleren).
 */
function passkeyFor(User $user, string $name = 'Mijn iPhone'): Passkey
{
    $id = DB::table('passkeys')->insertGetId([
        'authenticatable_id' => $user->id,
        'name' => $name,
        'credential_id' => base64_encode(random_bytes(16)),
        'data' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Passkey::query()->findOrFail($id);
}

/**
 * Doet alsof de browser een geldige passkey gaf (de echte controle zit in het package).
 */
class AcceptedPasskeyForTests extends FindPasskeyToAuthenticateAction
{
    public static ?Passkey $passkey = null;

    public function execute(string $publicKeyCredentialJson, string $passkeyOptionsJson): ?Passkey
    {
        return self::$passkey;
    }
}

function acceptPasskeyOf(?User $user): void
{
    AcceptedPasskeyForTests::$passkey = $user ? passkeyFor($user) : null;
    config(['passkeys.actions.find_passkey' => AcceptedPasskeyForTests::class]);
}

test('passkeys are linked to the shared domain of the site', function () {
    config(['passkeys.relying_party.id' => 'tbv-tripleb.test']);

    $this->getJson(route('passkeys.authentication_options'))
        ->assertOk()
        ->assertJsonPath('rpId', 'tbv-tripleb.test');
});

test('the login page offers logging in with a passkey', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Inloggen met passkey')
        ->assertSee(route('passkeys.login'));
});

test('a player can log in with a passkey', function () {
    $player = User::factory()->player()->create();
    acceptPasskeyOf($player);

    $this->withSession(['passkey-authentication-options' => '{}'])
        ->post(route('passkeys.login'), ['start_authentication_response' => '{}'])
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($player);
});

test('an unknown passkey is refused', function () {
    acceptPasskeyOf(null);

    $this->from(route('login'))
        ->withSession(['passkey-authentication-options' => '{}'])
        ->post(route('passkeys.login'), ['start_authentication_response' => '{}'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('authenticatePasskey::message');

    $this->assertGuest();
});

test('someone who may not use the app is logged out again after a passkey login', function () {
    $siteUser = User::factory()->player('user')->create();
    acceptPasskeyOf($siteUser);

    $this->withSession(['passkey-authentication-options' => '{}'])
        ->post(route('passkeys.login'), ['start_authentication_response' => '{}']);

    $this->get('/')->assertRedirect(route('login'))->assertSessionHas('loginMessage');
    $this->assertGuest();
});

test('a player sees and manages their passkeys on their own page', function () {
    $player = User::factory()->player()->create();
    passkeyFor($player, 'Mijn iPhone');

    Livewire::actingAs($player)->test('pages::player', ['player' => $player])
        ->assertSee('Passkeys')
        ->assertSee('Mijn iPhone');

    Livewire::actingAs(User::factory()->player()->create())->test('pages::player', ['player' => $player])
        ->assertDontSee('Mijn iPhone');
});

test('registering a passkey starts with options for the shared domain', function () {
    config(['passkeys.relying_party.id' => 'tbv-tripleb.test']);
    $player = User::factory()->player()->create();

    $options = Livewire::actingAs($player)->test('passkey-manager')
        ->set('name', 'Mijn iPhone')
        ->call('registerOptions')
        ->assertHasNoErrors()
        ->effects['returns'][0];

    expect($options['rp']['id'])->toBe('tbv-tripleb.test')
        ->and(session('passkey-registration-options'))->not->toBeNull();
});

test('a passkey needs a name', function () {
    Livewire::actingAs(User::factory()->player()->create())->test('passkey-manager')
        ->call('registerOptions')
        ->assertHasErrors('name');
});

test('a broken passkey from the browser is not stored', function () {
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('passkey-manager')
        ->set('name', 'Mijn iPhone')
        ->call('registerOptions')
        ->call('store', '{"kapot": true}')
        ->assertHasErrors('name');

    expect($player->passkeys()->count())->toBe(0);
});

test('a player can only delete their own passkeys', function () {
    $player = User::factory()->player()->create();
    $own = passkeyFor($player);
    $other = passkeyFor(User::factory()->player()->create());

    Livewire::actingAs($player)->test('passkey-manager')
        ->call('delete', $other->id)
        ->call('delete', $own->id);

    expect(Passkey::query()->pluck('id')->all())->toBe([$other->id]);
});
