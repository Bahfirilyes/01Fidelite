<?php

use App\Http\Controllers\Salon\KeyController;
use App\Http\Controllers\Salon\LinkController;
use Illuminate\Support\Facades\Route;

// API pour 01Salon (clé de liaison en jeton Bearer)
Route::middleware(['api', 'throttle:120,1,salon'])->prefix('api/salon')->group(function () {
    Route::post('/link', [LinkController::class, 'link']);
    Route::delete('/link', [LinkController::class, 'unlink']);
    Route::post('/stamp', [LinkController::class, 'stamp']);
    Route::post('/notify', [LinkController::class, 'notify']);
});

// espace commerçant : clé de liaison
Route::middleware(['web', 'auth', 'shop'])->prefix('dashboard')->group(function () {
    Route::post('/salon-cle', [KeyController::class, 'store'])->name('salon.key');
    Route::delete('/salon-cle', [KeyController::class, 'destroy'])->name('salon.key.destroy');
});
