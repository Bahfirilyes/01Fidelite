<?php

use App\Http\Controllers\AdminApi\AccountController;
use App\Http\Controllers\AdminApi\SettingsController;
use App\Http\Controllers\AppleWalletServiceController;
use App\Http\Middleware\AdminApiToken;
use Illuminate\Support\Facades\Route;

// API d'administration, appelée par l'admin central 01Consulting
Route::middleware(AdminApiToken::class)->prefix('admin')->group(function () {
    Route::get('/meta', [AccountController::class, 'meta']);
    Route::get('/accounts', [AccountController::class, 'index']);
    Route::post('/accounts', [AccountController::class, 'store']);
    Route::get('/accounts/{shop}', [AccountController::class, 'show']);
    Route::put('/accounts/{shop}', [AccountController::class, 'update']);
    Route::post('/accounts/{shop}/extend', [AccountController::class, 'extend']);
    Route::post('/accounts/{shop}/offer', [AccountController::class, 'applyOffer']);
    Route::post('/accounts/{shop}/password', [AccountController::class, 'resetPassword']);
    Route::post('/accounts/{shop}/impersonate', [AccountController::class, 'impersonate']);
    Route::delete('/accounts/{shop}', [AccountController::class, 'destroy']);
    Route::get('/settings', [SettingsController::class, 'show']);
    Route::put('/settings', [SettingsController::class, 'update']);
    Route::post('/settings/test-mail', [SettingsController::class, 'testMail']);
    Route::post('/reminders', [SettingsController::class, 'runReminders']);
    Route::get('/whatsapp', [\App\Http\Controllers\AdminApi\WhatsAppController::class, 'show']);
    Route::put('/whatsapp', [\App\Http\Controllers\AdminApi\WhatsAppController::class, 'update']);
    Route::get('/whatsapp/prospects', [\App\Http\Controllers\AdminApi\WhatsAppController::class, 'prospects']);
    Route::put('/whatsapp/flash-offer', [\App\Http\Controllers\AdminApi\WhatsAppController::class, 'flashOffer']);
    Route::post('/whatsapp/payments/{payment}/cancel', [\App\Http\Controllers\AdminApi\WhatsAppController::class, 'cancelPayment']);
    Route::post('/whatsapp/campaign/check', [\App\Http\Controllers\AdminApi\CampaignController::class, 'check']);
    Route::post('/whatsapp/campaign/send', [\App\Http\Controllers\AdminApi\CampaignController::class, 'send']);
    Route::delete('/whatsapp/lessons/{lesson}', [\App\Http\Controllers\AdminApi\WhatsAppController::class, 'forgetLesson']);
    Route::get('/whatsapp/orders', [\App\Http\Controllers\AdminApi\WhatsAppController::class, 'orders']);
});

// Service web Apple Wallet : mises à jour des cartes sur les iPhone (adresse inscrite dans chaque carte)
Route::prefix('wallet/apple/v1')->middleware('throttle:120,1,applewallet')->group(function () {
    Route::post('/devices/{device}/registrations/{passType}/{serial}', [AppleWalletServiceController::class, 'register']);
    Route::delete('/devices/{device}/registrations/{passType}/{serial}', [AppleWalletServiceController::class, 'unregister']);
    Route::get('/devices/{device}/registrations/{passType}', [AppleWalletServiceController::class, 'updated']);
    Route::get('/passes/{passType}/{serial}', [AppleWalletServiceController::class, 'pass']);
    Route::post('/log', [AppleWalletServiceController::class, 'log']);
});

// Assistant WhatsApp : webhook de l'API WhatsApp Cloud (adresse à inscrire dans l'application Meta)
Route::get('/whatsapp/webhook', [\App\Http\Controllers\WhatsApp\WebhookController::class, 'verify']);
Route::post('/whatsapp/webhook', [\App\Http\Controllers\WhatsApp\WebhookController::class, 'receive'])->middleware('throttle:600,1,whatsapp');
