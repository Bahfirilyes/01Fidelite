<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\AppIconController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Dashboard\CardSettingsController;
use App\Http\Controllers\Dashboard\CustomerController;
use App\Http\Controllers\Dashboard\HomeController;
use App\Http\Controllers\Dashboard\NotificationController;
use App\Http\Controllers\Dashboard\PosterController;
use App\Http\Controllers\Dashboard\ScanController;
use App\Http\Controllers\Dashboard\SettingsController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

// Politique de confidentialité (exigée par Meta pour l'application WhatsApp)
Route::view('/confidentialite', 'legal.privacy')->name('privacy');

// Carte client (publique)
Route::prefix('c/{shop:slug}')->name('card.')->group(function () {
    Route::get('/', [CardController::class, 'join'])->name('join');
    Route::post('/', [CardController::class, 'store'])->middleware('throttle:10,1')->name('store');
    Route::get('/retrouver', [CardController::class, 'recoverForm'])->name('recover');
    Route::post('/retrouver', [CardController::class, 'recover'])->middleware('throttle:5,1');
    Route::get('/k/{token}', [CardController::class, 'show'])->name('show');
    Route::post('/k/{token}/stamp', [CardController::class, 'stamp'])->middleware('throttle:20,1')->name('stamp');
    Route::post('/k/{token}/redeem', [CardController::class, 'redeem'])->middleware('throttle:20,1')->name('redeem');
    Route::post('/k/{token}/push', [CardController::class, 'subscribe'])->middleware('throttle:10,1')->name('push');
    Route::delete('/k/{token}/push', [CardController::class, 'unsubscribe'])->middleware('throttle:10,1');
    Route::post('/k/{token}/push/log', [CardController::class, 'pushLog'])->middleware('throttle:5,1')->name('push.log');
    Route::post('/k/{token}/install/log', [CardController::class, 'installLog'])->middleware('throttle:10,1,install')->name('install.log');
    Route::get('/k/{token}/manifest.webmanifest', [CardController::class, 'manifest'])->name('manifest');
    // commerce lié à 01Salon : la file et les rendez-vous du salon dans la carte (une seule carte)
    Route::prefix('/k/{token}/salon')->name('salon.')->controller(\App\Http\Controllers\CardSalonController::class)->middleware('throttle:60,1')->group(function () {
        Route::get('/', 'state')->name('state');
        Route::post('/telephone', 'phone')->middleware('throttle:10,1')->name('phone');
        Route::post('/tour', 'takeTicket')->name('ticket');
        Route::post('/tour/annuler', 'cancelTicket')->name('ticket.cancel');
        Route::get('/creneaux', 'slots')->name('slots');
        Route::post('/rdv', 'book')->middleware('throttle:10,1')->name('book');
        Route::post('/rdv/{booking}/annuler', 'cancelBooking')->whereNumber('booking')->name('book.cancel');
    });
    Route::get('/k/{token}/wallet/google', [WalletController::class, 'google'])->middleware('throttle:10,1,wallet')->name('wallet.google');
    Route::get('/k/{token}/wallet/apple', [WalletController::class, 'apple'])->middleware('throttle:10,1,wallet')->name('wallet.apple');
});

// Langue de l'espace commerçant (arabe par défaut)
Route::post('/langue/{locale}', LocaleController::class)->name('locale');

// Icônes d'écran d'accueil (carte d'un commerce, espace commerçant)
Route::get('/icone/{shop:slug}/{size}-{version}.png', [AppIconController::class, 'shop'])->whereNumber('size')->name('card.icon');
Route::get('/icone/app-{size}.png', [AppIconController::class, 'app'])->whereNumber('size')->name('app.icon');
Route::get('/app.webmanifest', [AppIconController::class, 'manifest'])->name('app.manifest');

// Images des cartes Wallet (téléchargées par Google)
Route::get('/wallet/strip/{token}/{version}.png', [WalletController::class, 'strip'])->name('wallet.strip');
Route::get('/wallet/icon/{shop:slug}/{version}.png', [WalletController::class, 'icon'])->name('wallet.icon');

// Authentification
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1');
});
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Scan de la carte d'un client par le commerçant (le QR de la carte ouvre cette adresse)
Route::middleware(['auth', 'shop'])->group(function () {
    // adresse courte du QR code de la carte (déjà dans les cartes Wallet) : mène à la fiche dans l'espace commerçant
    Route::get('/s/{token}', fn (string $token) => redirect()->route('scan.show', $token))->name('scan.short');
});

// Espace commerçant
Route::middleware(['auth', 'shop'])->prefix('dashboard')->group(function () {
    Route::get('/', HomeController::class)->name('dashboard');

    Route::get('/clients', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('/clients/{customer}/stamp', [CustomerController::class, 'stamp'])->name('customers.stamp');
    Route::post('/clients/{customer}/redeem', [CustomerController::class, 'redeem'])->name('customers.redeem');
    Route::post('/clients/{customer}/relaunch', [CustomerController::class, 'relaunch'])->name('customers.relaunch');
    Route::delete('/clients/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications', [NotificationController::class, 'send'])->middleware('throttle:20,1')->name('notifications.send');
    Route::put('/notifications/auto', [NotificationController::class, 'auto'])->name('notifications.auto');
    Route::put('/notifications/textes', [NotificationController::class, 'texts'])->name('notifications.texts');

    Route::get('/scanner', [ScanController::class, 'index'])->name('scan.index');
    // fiche du client scanné : sous /dashboard, dans le périmètre de l'appli commerçant installée
    Route::get('/s/{token}', [ScanController::class, 'show'])->name('scan.show');
    Route::post('/s/{token}/stamp', [ScanController::class, 'stamp'])->name('scan.stamp');
    Route::post('/s/{token}/redeem', [ScanController::class, 'redeem'])->name('scan.redeem');

    Route::get('/carte', [CardSettingsController::class, 'edit'])->name('card.edit');
    Route::put('/carte', [CardSettingsController::class, 'update'])->name('card.update');
    Route::post('/carte/code', [CardSettingsController::class, 'regenerateCode'])->name('card.code');

    Route::get('/affiche', [PosterController::class, 'index'])->name('poster.index');
    Route::get('/affiche/imprimer', [PosterController::class, 'print'])->name('poster.print');
    Route::get('/affiche/qr.svg', [PosterController::class, 'qr'])->name('poster.qr');

    Route::get('/acces', [\App\Http\Controllers\Dashboard\AccessController::class, 'edit'])->name('access.edit');
    Route::put('/acces', [\App\Http\Controllers\Dashboard\AccessController::class, 'update'])->name('access.update');

    Route::get('/parametres', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/parametres', [SettingsController::class, 'update'])->name('settings.update');
});

// Lien de connexion envoyé sur WhatsApp par le robot après création de la carte (signé, 7 jours)
Route::get('/bienvenue/{user}', \App\Http\Controllers\Auth\WhatsAppWelcomeController::class)->middleware('throttle:20,1')->name('whatsapp.welcome');

// Connexion depuis l'admin central (lien signé à usage unique)
Route::get('/sso/{user}', [SsoController::class, 'login'])->middleware('signed')->name('sso');
Route::post('/sso/leave', [SsoController::class, 'leave'])->middleware('auth')->name('sso.leave');
