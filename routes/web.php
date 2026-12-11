<?php

use App\Http\Middleware\EnsurePlayer;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::livewire('/login', 'pages::auth.login')->name('login');
    Route::livewire('/login/code', 'pages::auth.two-factor')->name('two-factor.login');
});

Route::passkeys();

Route::middleware(['auth', EnsurePlayer::class])->group(function () {
    Route::livewire('/', 'pages::home')->name('home');
    Route::livewire('/spel', 'pages::game')->name('game');
    Route::livewire('/stand', 'pages::standings')->name('standings');
    Route::livewire('/spelers', 'pages::players')->name('players');
    Route::livewire('/spelers/{player:username}', 'pages::player')->name('players.show');
    Route::livewire('/profiel', 'pages::profile')->name('profile');
    Route::livewire('/historie', 'pages::history')->name('history');
    Route::livewire('/chat', 'pages::chat')->name('chat');
    Route::livewire('/agenda', 'pages::agenda.index')->name('agenda.index');
    Route::livewire('/agenda/nieuw', 'pages::agenda.create')->name('agenda.create');
    Route::livewire('/agenda/{event}', 'pages::agenda.show')->name('agenda.show');

    Route::post('/logout', function () {
        auth()->guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
