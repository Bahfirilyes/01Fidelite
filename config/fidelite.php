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
     * Thèmes de la page client (carte de fidélité) : nom, description, polices
     * Bunny Fonts (latin / arabe) et couleurs d'aperçu (fond, carte, texte).
     * La couleur du commerce reste l'accent de chaque thème. CSS : resources/css/card-themes.css
     */
    'themes' => [
        'classique' => [
            'name' => 'Classique', 'desc' => 'Carte en dégradé de votre couleur, fond clair. Convient à tous.',
            'fonts' => 'plus-jakarta-sans:400,600,700,800', 'fonts_ar' => 'cairo:400,600,700,800',
            'preview' => ['#f5f7fa', 'brand', '#16233b'],
        ],
        'minimal' => [
            'name' => 'Minimal', 'desc' => 'Blanc, net, sans effet. La carte est bordée de votre couleur.',
            'fonts' => 'dm-sans:400,500,700', 'fonts_ar' => 'tajawal:400,500,700,800',
            'preview' => ['#ffffff', '#ffffff', '#111111'],
        ],
        'nuit' => [
            'name' => 'Nuit', 'desc' => 'Fond sombre et titres élégants. Lounge, chicha, barbier.',
            'fonts' => 'dm-sans:400,500,700|playfair-display:600,700', 'fonts_ar' => 'cairo:400,600,700|amiri:400,700',
            'preview' => ['#111113', '#1c1c1f', '#f3efe7'],
        ],
        'kraft' => [
            'name' => 'Kraft', 'desc' => 'Carte en papier kraft, tampons à l\'encre, écriture manuscrite. Café, boulangerie.',
            'fonts' => 'karla:400,500,700|caveat:600,700', 'fonts_ar' => 'cairo:400,600,700|reem-kufi:500,700',
            'preview' => ['#efe6d6', '#c8a477', '#3b2a1a'],
        ],
        'pop' => [
            'name' => 'Pop', 'desc' => 'Couleurs franches, contours noirs épais. Snack, glacier, jeunes clients.',
            'fonts' => 'rubik:400,500,700,800,900', 'fonts_ar' => 'rubik:400,500,700,800,900',
            'preview' => ['tint', 'brand', '#111111'],
        ],
        'elegant' => [
            'name' => 'Élégant', 'desc' => 'Ivoire et noir, filets fins, typographie raffinée. Beauté, parfumerie.',
            'fonts' => 'jost:400,500,600|cormorant-garamond:500,600,700', 'fonts_ar' => 'amiri:400,700',
            'preview' => ['#f8f5ef', '#16130f', '#1f1b16'],
        ],
        'aurore' => [
            'name' => 'Aurore', 'desc' => 'Page entière à votre couleur, panneaux en verre dépoli. Moderne : sport, téléphonie.',
            'fonts' => 'outfit:400,500,600,700,800', 'fonts_ar' => 'tajawal:400,500,700,800',
            'preview' => ['brand', 'glass', '#ffffff'],
        ],
    ],

    /*
     * Formules. null = illimité.
     *  - max_customers : nombre de clients (cartes) au maximum
     *  - stats         : statistiques détaillées (sinon : chiffres du jour)
     *  - relaunch      : liste « clients à relancer » + messages WhatsApp
     *  - links         : avis Google et réseaux sociaux sur la carte
     *  - push          : notifications sur le téléphone des clients (message à tous + rappels automatiques)
     *  - themes        : thèmes de la page client proposés (null = tous)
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
            'themes' => ['classique', 'minimal'],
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
            'themes' => ['classique', 'minimal', 'nuit', 'kraft'],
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
            'themes' => null,        // tous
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
