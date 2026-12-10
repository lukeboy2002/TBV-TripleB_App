<?php

use Laravel\Fortify\Features;

/*
| Fortify wordt in de app alleen gebruikt voor tweestapsverificatie, met dezelfde
| kolommen en instellingen als op de website. De routes van Fortify staan uit
| (zie AppServiceProvider): de app heeft een eigen inlogscherm en profielpagina.
*/
return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'username',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web'],
    'limiters' => [],
    'views' => false,
    'features' => [
        // Gelijk aan de website: eerst de code uit de authenticator-app bevestigen voordat 2FA aan staat.
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],
];
