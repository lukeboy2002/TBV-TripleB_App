<?php

use App\Models\User;
use Livewire\Livewire;

test('a player can log in with the website password', function () {
    $user = User::factory()->player()->create();

    Livewire::test('pages::auth.login')
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
});

test('a user without the member or admin role cannot log in', function () {
    $user = User::factory()->player('user')->create();

    Livewire::test('pages::auth.login')
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors('email');

    $this->assertGuest();
});

test('a banned player cannot log in', function () {
    $user = User::factory()->banned()->player()->create();

    Livewire::test('pages::auth.login')
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors('email');

    $this->assertGuest();
});

test('a wrong password is rejected', function () {
    $user = User::factory()->player()->create();

    Livewire::test('pages::auth.login')
        ->set('email', $user->email)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors('email');

    $this->assertGuest();
});

test('a player who gets banned is logged out on the next request', function () {
    $user = User::factory()->player()->create();
    $user->update(['is_banned' => true]);

    $this->actingAs($user)->get(route('game'))->assertRedirect(route('login'));

    $this->assertGuest();
});

test('the admin can log in even though they are not a player', function () {
    $admin = User::factory()->player('admin')->create();

    Livewire::test('pages::auth.login')
        ->set('email', $admin->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin);
});
