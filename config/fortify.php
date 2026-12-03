<?php

use Laravel\Fortify\Features;

return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    'lowercase_usernames' => true,

    // Where users land after logging in or registering.
    'home' => '/miners',

    'prefix' => '',

    'domain' => null,

    'middleware' => ['web'],

    // Rate limiters are defined in App\Providers\FortifyServiceProvider.
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],

    'views' => true,

    'features' => [
        Features::registration(),
        Features::twoFactorAuthentication([
            // The user must prove the authenticator works (enter a valid code) before 2FA is switched on.
            'confirm' => true,
            // Enabling, disabling or regenerating recovery codes requires the password again.
            'confirmPassword' => true,
        ]),
    ],

];
