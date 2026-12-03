<?php

use App\Http\Controllers\AvatarController;
use App\Http\Controllers\MinerController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

/*
| Login, logout, registration, two-factor challenge/setup and password
| confirmation routes are registered by Laravel Fortify (config/fortify.php).
*/

Route::redirect('/', '/miners');

Route::middleware('auth')->group(function () {
    Route::get('/miners', [MinerController::class, 'index'])->name('miners.index');
    Route::get('/miners/create', [MinerController::class, 'create'])->name('miners.create');
    Route::post('/miners', [MinerController::class, 'store'])
        ->middleware('throttle:miner-writes')
        ->name('miners.store');

    // Changing where a miner sends its hashrate changes who gets paid, so it needs:
    // ownership (policy, 404 for anyone else), a recently confirmed password,
    // and a rate limit on the write.
    Route::get('/miners/{miner}/pool', [MinerController::class, 'editPool'])
        ->middleware('password.confirm')
        ->can('update', 'miner')
        ->name('miners.pool.edit');

    Route::put('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware(['password.confirm', 'throttle:pool-updates'])
        ->can('update', 'miner')
        ->name('miners.pool.update');

    // Shows the 2FA setup key and recovery codes, so it needs a recent password,
    // like Fortify's own two-factor endpoints.
    Route::get('/profile', [ProfileController::class, 'show'])
        ->middleware('password.confirm')
        ->name('profile.show');
    Route::post('/profile/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:avatar-uploads')
        ->name('avatar.update');
    Route::get('/avatars/{user}', [AvatarController::class, 'show'])->name('avatar.show');
});
