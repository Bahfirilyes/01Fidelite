<?php

use App\Http\Controllers\AdminApi\AccountController;
use App\Http\Controllers\AdminApi\SettingsController;
use App\Http\Middleware\AdminApiToken;
use Illuminate\Support\Facades\Route;

// API d'administration, appelée par l'admin central 01Solutions
Route::middleware(AdminApiToken::class)->prefix('admin')->group(function () {
    Route::get('/meta', [AccountController::class, 'meta']);
    Route::get('/accounts', [AccountController::class, 'index']);
    Route::post('/accounts', [AccountController::class, 'store']);
    Route::get('/accounts/{shop}', [AccountController::class, 'show']);
    Route::put('/accounts/{shop}', [AccountController::class, 'update']);
    Route::post('/accounts/{shop}/extend', [AccountController::class, 'extend']);
    Route::post('/accounts/{shop}/password', [AccountController::class, 'resetPassword']);
    Route::post('/accounts/{shop}/impersonate', [AccountController::class, 'impersonate']);
    Route::delete('/accounts/{shop}', [AccountController::class, 'destroy']);
    Route::get('/settings', [SettingsController::class, 'show']);
    Route::put('/settings', [SettingsController::class, 'update']);
    Route::post('/settings/test-mail', [SettingsController::class, 'testMail']);
    Route::post('/reminders', [SettingsController::class, 'runReminders']);
});
