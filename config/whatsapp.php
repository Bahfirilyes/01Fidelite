<?php

/*
 * Assistant WhatsApp : Claude répond aux messages reçus sur le numéro WhatsApp Business
 * (API WhatsApp Cloud de Meta, en coexistence avec l'application WhatsApp Business).
 */
return [
    // Interrupteur général : à false, les messages sont enregistrés mais Claude ne répond pas
    'enabled' => (bool) env('WHATSAPP_BOT_ENABLED', false),
    // interrupteur de l'admin central (réglage en base « whatsapp_paused ») : true = le robot ne répond plus
    'paused' => false,

    // Meta : application développeur et numéro
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),       // choisi par nous, recopié dans Meta (Webhook)
    'app_secret' => env('WHATSAPP_APP_SECRET'),           // clé secrète de l'application Meta (signature des webhooks)
    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),       // jeton permanent d'un utilisateur système
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'), // identifiant du numéro (pas le numéro lui-même)
    'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),

    // Lien donné aux commerçants pour créer leur carte (démo en direct puis inscription)
    'signup_url' => env('WHATSAPP_SIGNUP_URL', 'https://01consulting.eu/dz/fidelite.html#essai'),

    // Intelligence qui rédige les réponses : gemini (formule gratuite de Google) ou claude (payant, à la consommation)
    'ai' => env('WHATSAPP_AI', 'gemini'),

    // Gemini : clé créée sur aistudio.google.com. Formule gratuite : Google utilise les conversations pour ses produits.
    'gemini_key' => env('GEMINI_API_KEY'),
    'gemini_model' => env('WHATSAPP_GEMINI_MODEL', 'gemini-3.8-flash'),

    // Claude
    'model' => env('WHATSAPP_CLAUDE_MODEL', 'claude-opus-5-6'),
    'effort' => env('WHATSAPP_CLAUDE_EFFORT', 'low'),     // low | medium | high : low = réponses rapides
    'history' => 40,                                      // derniers messages envoyés à Claude

    // Attente avant de répondre, pour regrouper les messages envoyés à la suite (secondes)
    'debounce' => (int) env('WHATSAPP_DEBOUNCE', 6),

    // Quand le propriétaire répond lui-même depuis son téléphone, le robot peut se taire dans cette conversation (heures).
    // 0 = le robot continue de répondre (ses réponses tiennent compte de ce que le propriétaire a écrit).
    'human_pause_hours' => (int) env('WHATSAPP_HUMAN_PAUSE_HOURS', 0),
];
