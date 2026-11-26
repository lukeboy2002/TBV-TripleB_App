<?php

use App\Http\Middleware\EnsurePlayer;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::livewire('/login', 'pages::auth.login')->name('login');
});

Route::middleware(['auth', EnsurePlayer::class])->group(function () {
    Route::livewire('/', 'pages::game')->name('game');
    Route::livewire('/stand', 'pages::standings')->name('standings');
    Route::livewire('/spelers', 'pages::players')->name('players');
    Route::livewire('/historie', 'pages::history')->name('history');

    Route::post('/logout', function () {
        auth()->guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
