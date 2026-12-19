<?php

return [
    // Langues proposées pour les cartes
    'locales' => [
        'fr' => 'Français',
        'ar' => 'العربية',
        'en' => 'English',
    ],

    // Inscription libre des commerçants depuis /register
    'registration' => env('FIDELITE_REGISTRATION', true),

    // Durée de l'essai gratuit de la formule d'essai à l'inscription (jours)
    'trial_days' => (int) env('FIDELITE_TRIAL_DAYS', 14),

    // Types d'activité proposés à l'inscription
    'activities' => [
        'cafe' => 'Café / salon de thé', 'restaurant' => 'Restaurant / fast-food', 'patisserie' => 'Pâtisserie / boulangerie',
        'coiffeur' => 'Coiffeur / barbier', 'beaute' => 'Institut de beauté', 'parfumerie' => 'Parfumerie / cosmétiques',
        'boucherie' => 'Boucherie', 'epicerie' => 'Épicerie / fruits et légumes', 'pressing' => 'Pressing / laverie',
        'sport' => 'Salle de sport', 'hammam' => 'Hammam / spa', 'telephonie' => 'Téléphonie', 'autre' => 'Autre',
    ],

    /*
     * Formules. null = illimité.
     *  - max_customers : nombre de clients (cartes) au maximum
     *  - stats         : statistiques détaillées (sinon : chiffres du jour)
     *  - relaunch      : liste « clients à relancer » + messages WhatsApp
     *  - links         : avis Google et réseaux sociaux sur la carte
     *  - push          : notifications sur le téléphone des clients (message à tous + rappels automatiques)
     *  - branding      : mention « Carte par 01Fidélité » sur la carte client
     * À l'échéance, le commerce repasse sur la formule « fallback_plan » au lieu d'être coupé.
     */
    'plans' => [
        'gratuit' => [
            'name' => 'Gratuit',
            'tagline' => 'Pour essayer, sans limite de durée.',
            'max_customers' => 30,
            'locales' => ['fr', 'ar'],
            'stats' => false,
            'relaunch' => false,
            'links' => false,
            'push' => false,
            'branding' => true,
        ],
        'essentiel' => [
            'name' => 'Essentiel',
            'tagline' => 'La carte à tampons, en mieux.',
            'max_customers' => 300,
            'locales' => ['fr', 'ar', 'en'],
            'stats' => true,
            'relaunch' => false,
            'links' => true,
            'push' => true,
            'branding' => false,
        ],
        'pro' => [
            'name' => 'Pro',
            'tagline' => 'Des clients qui reviennent.',
            'max_customers' => null,
            'locales' => ['fr', 'ar', 'en'],
            'stats' => true,
            'relaunch' => true,
            'links' => true,
            'push' => true,
            'branding' => false,
        ],
    ],

    // formule accordée pendant l'essai gratuit, et formule appliquée après l'échéance
    'trial_plan' => 'pro',
    'fallback_plan' => 'gratuit',

    // relances : client absent depuis N jours
    'absent_days' => 21,

    // Notifications Web Push (clés VAPID : php artisan fidelite:vapid)
    'push' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:contact@01solutions.dz'),
        'broadcast_per_day' => 1,     // messages « à tous les clients » par jour et par commerce
        'auto_gap_days' => 7,         // au plus un rappel automatique par client et par semaine
        'one_left_after_days' => 2,   // « plus qu'un tampon » : N jours après le dernier tampon
        'ready_after_days' => 3,      // « cadeau prêt » : N jours après avoir rempli la carte
        'auto_hour' => 11,            // heure d'envoi des rappels automatiques
        'force_ipv4' => (bool) env('PUSH_FORCE_IPV4', false),
    ],

    // Lien vers le site commercial
    'vendor_name' => env('FIDELITE_VENDOR', '01Solutions'),
    'vendor_url' => env('FIDELITE_VENDOR_URL', 'http://localhost/dolidz-site/'),
    // WhatsApp de 01Solutions (format 213XXXXXXXXX) : bouton « Renouveler » côté commerçant
    'vendor_whatsapp' => env('FIDELITE_VENDOR_WHATSAPP'),

    // rappels d'échéance envoyés par e-mail au commerçant, N jours avant (0 = le jour même)
    'reminder_days' => [7, 3, 1, 0],
    // échéance considérée « proche » dans l'admin
    'expiring_days' => 7,
];
