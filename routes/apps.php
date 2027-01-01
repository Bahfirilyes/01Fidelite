<?php

use App\Http\Controllers\Apps\ApiController;
use App\Http\Controllers\Apps\AppsController;
use App\Http\Middleware\AppsToken;
use Illuminate\Support\Facades\Route;

// « Mes applications » : passage d'une appli 01Consulting à l'autre et activation en un clic
Route::middleware(['api', AppsToken::class, 'throttle:60,1,apps'])->prefix('api/apps')->group(function () {
    Route::post('/provision', [ApiController::class, 'provision']);
    Route::post('/sso', [ApiController::class, 'sso']);
    Route::post('/sync', [ApiController::class, 'sync']);
    Route::post('/settings', [ApiController::class, 'settings']);
    Route::post('/settings/save', [ApiController::class, 'saveSettings']);
});

Route::middleware(['web', 'auth', config('apps.panel')])->group(function () {
    Route::get('/applications', [AppsController::class, 'index'])->name('apps.index');
    Route::post('/applications/{app}/activer', [AppsController::class, 'activate'])->middleware('throttle:5,1')->name('apps.activate');
    Route::post('/applications/{app}/ouvrir', [AppsController::class, 'open'])->middleware('throttle:30,1')->name('apps.open');
    Route::put('/applications/{app}/parametres/{section}', [AppsController::class, 'saveSettings'])->middleware('throttle:30,1')->name('apps.settings');
});
