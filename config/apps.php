<?php

/*
 * « Mes applications » : les applis 01Consulting d'un commerçant, avec passage de l'une à l'autre
 * sans mot de passe, et activation d'une nouvelle appli en un clic (compte créé avec le même e-mail
 * et le même mot de passe). Fichier identique dans MenuQR, 01Fidélité et 01Salon (sauf 'self').
 * Les applis se parlent de serveur à serveur avec le jeton partagé APPS_TOKEN.
 */
return [
    'self' => env('APPS_SELF', 'fidelite'),
    'token' => env('APPS_TOKEN'),
    // middleware de l'espace commerçant (menu complet sur la page « Mes applications »)
    'panel' => 'shop',

    'catalog' => [
        'fidelite' => [
            'name' => '01Fidélité',
            'icon' => '🎁',
            'desc' => 'Carte de fidélité digitale : vos clients reviennent plus souvent.',
            'for' => 'Tous les commerces',
            'url' => env('APPS_FIDELITE_URL', 'http://127.0.0.1:8001'),
            'site' => env('APPS_FIDELITE_SITE', 'https://01consulting.eu/dz/fidelite.html'),
        ],
        'salon' => [
            'name' => '01Salon',
            'icon' => '💈',
            'desc' => 'File d\'attente et rendez-vous en ligne pour salons de coiffure et de beauté.',
            'for' => 'Coiffeurs, barbiers, instituts de beauté',
            'url' => env('APPS_SALON_URL', 'http://127.0.0.1:8003'),
            'site' => env('APPS_SALON_SITE', 'https://01consulting.eu/dz/solution.html?id=salon'),
        ],
        'menuqr' => [
            'name' => 'MenuQR',
            'icon' => '🍽️',
            'desc' => 'Menu QR code et commandes sur WhatsApp.',
            'for' => 'Restaurants, cafés, fast-foods',
            'url' => env('APPS_MENUQR_URL', 'http://127.0.0.1:8000'),
            'site' => env('APPS_MENUQR_SITE', 'https://01consulting.eu/dz/solution.html?id=menuqr'),
        ],
    ],
];
