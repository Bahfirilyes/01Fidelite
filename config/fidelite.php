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

    /*
     * Offre spéciale annuelle : 1 an de la formule « plan » au prix « price » au lieu de « regular » (DA),
     * jusqu'au « until » inclus. Annoncée par le robot WhatsApp ; un clic dans l'admin central l'applique.
     */
    // Aucune offre en cours depuis les prix du 27/12/2026 (Pro 5 900 DA/an) : FIDELITE_OFFER_UNTIL vide = pas d'offre.
    'annual_offer' => [
        'plan' => 'pro',
        'price' => 5900,
        'regular' => 5900,
        'until' => env('FIDELITE_OFFER_UNTIL'),
    ],

    // Types d'activité proposés à l'inscription
    'activities' => [
        'cafe' => 'Café / salon de thé', 'restaurant' => 'Restaurant / fast-food', 'patisserie' => 'Pâtisserie / boulangerie',
        'coiffeur' => 'Coiffeur / barbier', 'beaute' => 'Institut de beauté', 'parfumerie' => 'Parfumerie / cosmétiques',
        'boucherie' => 'Boucherie', 'epicerie' => 'Épicerie / fruits et légumes', 'pressing' => 'Pressing / laverie',
        'sport' => 'Salle de sport', 'hammam' => 'Hammam / spa', 'telephonie' => 'Téléphonie', 'autre' => 'Autre',
    ],

    /*
     * Image affichée dans les tampons obtenus (le dernier tampon reste le cadeau).
     * path = tracé SVG 24×24 au trait ; « logo » = logo du commerce.
     * activities = activités pour lesquelles l'image est proposée par défaut à l'inscription.
     */
    'stamp_icons' => [
        'check' => ['name' => 'Coche', 'path' => 'M5 12.5l4.5 4.5L19 7.5'],
        'logo' => ['name' => 'Votre logo', 'path' => null],
        'coffee' => ['name' => 'Café', 'path' => 'M17 8h1a4 4 0 1 1 0 8h-1M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V8zM6 2v3M10 2v3M14 2v3', 'activities' => ['cafe']],
        'burger' => ['name' => 'Burger', 'path' => 'M4 11c0-4 3.6-7 8-7s8 3 8 7H4zM3 14.5h18M5 18h14a2 2 0 0 1-2 2.5H7A2 2 0 0 1 5 18z', 'activities' => ['restaurant']],
        'pizza' => ['name' => 'Pizza', 'path' => 'M12 3 3 19.5a16 16 0 0 0 18 0L12 3zM9 13h.01M14 15h.01M12 9.5h.01'],
        'cake' => ['name' => 'Gâteau', 'path' => 'M20 21v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1M2 21h20M7 8v3M12 8v3M17 8v3M7 4h.01M12 4h.01M17 4h.01', 'activities' => ['patisserie']],
        'scissors' => ['name' => 'Ciseaux', 'path' => 'M9 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0zM9 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0zM20 4 8.1 15.9M14.5 14.5 20 20M8.1 8.1 12 12', 'activities' => ['coiffeur']],
        'sparkle' => ['name' => 'Éclat', 'path' => 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15z', 'activities' => ['beaute', 'parfumerie', 'hammam']],
        'heart' => ['name' => 'Cœur', 'path' => 'M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7 7-7z'],
        'star' => ['name' => 'Étoile', 'path' => 'M12 2.5l2.9 5.9 6.6 1-4.8 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5-4.8-4.6 6.6-1L12 2.5z'],
        'bag' => ['name' => 'Sac', 'path' => 'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4H6zM3 6h18M16 10a4 4 0 0 1-8 0', 'activities' => ['epicerie', 'boucherie', 'telephonie']],
        'dumbbell' => ['name' => 'Haltère', 'path' => 'M6.5 6.5v11M17.5 6.5v11M3 9.5v5M21 9.5v5M6.5 12h11', 'activities' => ['sport']],
        'shirt' => ['name' => 'Vêtement', 'path' => 'M20.4 3.5 16 2a4 4 0 0 1-8 0L3.6 3.5a2 2 0 0 0-1.3 2.2l.6 3.5a1 1 0 0 0 1 .8H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.1a1 1 0 0 0 1-.8l.6-3.5a2 2 0 0 0-1.3-2.2z', 'activities' => ['pressing']],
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
     *  - wallet        : carte dans Apple Wallet / Google Wallet + alerte quand le client passe près du commerce
 *  - referral      : parrainage (le client gagne un tampon quand un ami qu'il a invité vient pour la première fois)
     * À l'échéance, le commerce repasse sur la formule « fallback_plan » au lieu d'être coupé.
     */
    'plans' => [
        'gratuit' => [
            'name' => 'Gratuit',
            'price' => 0,
            // plus proposée depuis le 27/12/2026 : seulement les commerces inscrits avant (shops.free_fallback)
            'tagline' => 'Pour essayer, sans limite de durée.',
            'max_customers' => 30,
            'locales' => ['fr', 'ar'],
            'stats' => false,
            'relaunch' => false,
            'links' => false,
            'push' => false,
            'themes' => ['classique', 'minimal'],
            'branding' => true,
            'wallet' => false,
            'referral' => false,
        ],
        'essentiel' => [
            'name' => 'Essentiel',
            'price' => 3500,     // DA par an
            'tagline' => 'La carte à tampons, en mieux.',
            'max_customers' => 300,
            'locales' => ['fr', 'ar', 'en'],
            'stats' => true,
            'relaunch' => false,
            'links' => true,
            'push' => true,
            'themes' => ['classique', 'minimal', 'nuit', 'kraft'],
            'branding' => true,       // mention « 01Fidélité » sur la carte (retirée en Pro)
            'wallet' => true,
            'referral' => true,
        ],
        'pro' => [
            'name' => 'Pro',
            'price' => 5900,     // DA par an
            'tagline' => 'Des clients qui reviennent.',
            'max_customers' => null,
            'locales' => ['fr', 'ar', 'en'],
            'stats' => true,
            'relaunch' => true,
            'links' => true,
            'push' => true,
            'themes' => null,        // tous
            'branding' => false,
            'wallet' => true,
            'referral' => true,
        ],
    ],

    // formule accordée pendant l'essai gratuit, et formule appliquée après l'échéance aux anciens inscrits
    // (shops.free_fallback) ; les autres sont bloqués jusqu'au paiement
    // affiche NFC fabriquée sur commande (DA, paiement unique)
    'nfc_price' => 1500,

    // packs avec 01Salon (file d'attente et rendez-vous des coiffeurs), prix par an ; 'was' = les deux séparément
    'packs' => [
        'pack_essentiel' => ['name' => 'Pack Essentiel 01Salon + 01Fidélité', 'price' => 7500, 'was' => 9400],
        'pack_pro' => ['name' => 'Pack Pro 01Salon + 01Fidélité', 'price' => 9900, 'was' => 13400],
    ],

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

    /*
     * Cartes Wallet (formules avec l'option « wallet »). Chaque service est actif dès que ses accès sont renseignés.
     * Google : console « Google Pay & Wallet » (Issuer ID) + clé JSON d'un compte de service Google Cloud.
     * Apple  : certificat « Pass Type ID » (.p12) du compte Apple Developer + certificat intermédiaire Apple WWDR.
     * Fichiers de clés : à placer dans storage/app/private/wallet/ (jamais dans public/ ni dans git).
     */
    'wallet' => [
        // Interrupteur général : cartes Apple / Google Wallet et alerte de proximité (en pause par défaut)
        'enabled' => (bool) env('FIDELITE_WALLET', false),
        'org_name' => env('WALLET_ORG_NAME', '01Fidélité'),
        'google' => [
            'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
            'key_file' => env('GOOGLE_WALLET_KEY_FILE', storage_path('app/private/wallet/google-service-account.json')),
            // préfixe des identifiants de cartes : différent en local et en production
            'prefix' => env('GOOGLE_WALLET_PREFIX', 'fid'),
        ],
        'apple' => [
            'pass_type_id' => env('APPLE_PASS_TYPE_ID'),       // ex. pass.com.01solutions.fidelite
            'team_id' => env('APPLE_TEAM_ID'),
            'cert_file' => env('APPLE_PASS_CERT', storage_path('app/private/wallet/apple-pass.p12')),
            'cert_password' => env('APPLE_PASS_CERT_PASSWORD', ''),
            'wwdr_file' => env('APPLE_WWDR_CERT', storage_path('app/private/wallet/AppleWWDRCAG4.pem')),
        ],
        // rayon (mètres) de l'alerte Apple autour du commerce ; Google fixe le sien
        'apple_radius' => 150,
    ],

    // Lien vers le site commercial
    'vendor_name' => env('FIDELITE_VENDOR', '01Consulting'),
    'vendor_url' => env('FIDELITE_VENDOR_URL', 'http://localhost/dolidz-site/'),
    // WhatsApp de 01Consulting (format 213XXXXXXXXX) : bouton « Renouveler » côté commerçant
    'vendor_whatsapp' => env('FIDELITE_VENDOR_WHATSAPP'),

    // rappels d'échéance envoyés par e-mail au commerçant, N jours avant (0 = le jour même)
    'reminder_days' => [7, 3, 1, 0],
    // échéance considérée « proche » dans l'admin
    'expiring_days' => 7,
];
