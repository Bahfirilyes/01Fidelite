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
    // compte BaridiMob (RIP) donné par le robot au client qui veut payer
    // numéro que le robot donne au prospect pour appeler le responsable (cas délicat, question sans réponse)
    'owner_phone' => env('WHATSAPP_OWNER_PHONE', '0699082386'),
    'payment_rip' => env('WHATSAPP_PAYMENT_RIP', '00799999002470242558'),
    // robot rallumé : il répond aux messages restés sans réponse depuis moins de N heures (24 h max chez WhatsApp)
    'catch_up_hours' => (float) env('WHATSAPP_CATCH_UP_HOURS', 23.5),

    // Meta : application développeur et numéro
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),       // choisi par nous, recopié dans Meta (Webhook)
    'app_secret' => env('WHATSAPP_APP_SECRET'),           // clé secrète de l'application Meta (signature des webhooks)
    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),       // jeton permanent d'un utilisateur système
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'), // identifiant du numéro (pas le numéro lui-même)
    'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),

    // Lien donné aux commerçants pour créer leur carte ; vide = la page d'inscription de l'application (/register)
    'signup_url' => env('WHATSAPP_SIGNUP_URL'),
    // vidéo de démonstration envoyée par le robot (MP4, 16 Mo max). Vide : public/video/01fidelite-demo.mp4
    'demo_video' => env('WHATSAPP_DEMO_VIDEO'),

    // vidéos de formation (public/video/formation), envoyées par le robot avec « [[VIDEO: clé]] » ;
    // quand envoyer chacune : resources/whatsapp/assistant.md, section « Vidéos de formation »
    'videos' => [
        'connexion' => ['file' => 'video/formation/01-connexion.mp4', 'caption' => 'تكوين 01Fidélité: الدخول إلى حسابك وتثبيت التطبيق'],
        'commerce' => ['file' => 'video/formation/02-mon-commerce.mp4', 'caption' => 'تكوين 01Fidélité: معلومات المحل والشعار والروابط'],
        'points' => ['file' => 'video/formation/03-carte-points.mp4', 'caption' => 'تكوين 01Fidélité: بطاقة النقاط حسب المبلغ'],
        'tampons' => ['file' => 'video/formation/04-carte-tampons.mp4', 'caption' => 'تكوين 01Fidélité: بطاقة الطوابع'],
        'themes' => ['file' => 'video/formation/05-themes.mp4', 'caption' => 'تكوين 01Fidélité: شكل البطاقة'],
        'premier-client' => ['file' => 'video/formation/06-premier-client.mp4', 'caption' => 'تكوين 01Fidélité: الملصق وأول زبون'],
        'caisse' => ['file' => 'video/formation/07-a-la-caisse.mp4', 'caption' => 'تكوين 01Fidélité: إعطاء النقاط وتسليم الهدية'],
        'clients' => ['file' => 'video/formation/08-clients.mp4', 'caption' => 'تكوين 01Fidélité: قائمة الزبائن والتذكير'],
        'notifications' => ['file' => 'video/formation/09-notifications.mp4', 'caption' => 'تكوين 01Fidélité: الإشعارات'],
        'parrainage' => ['file' => 'video/formation/10-parrainage-stats-pro.mp4', 'caption' => 'تكوين 01Fidélité: الإحالة والإحصائيات وباقة Pro'],
        'iphone' => ['file' => 'video/formation/11-installer-iphone.mp4', 'caption' => 'كيف يثبّت زبونك بطاقة الوفاء على الآيفون، في 4 لمسات'],
        'formation' => ['file' => 'video/formation/formation-complete.mp4', 'caption' => 'تكوين 01Fidélité كامل، خطوة بخطوة'],
    ],

    // Intelligence qui rédige les réponses : gemini (formule gratuite de Google) ou claude (payant, à la consommation)
    'ai' => env('WHATSAPP_AI', 'gemini'),

    // Gemini : clé créée sur aistudio.google.com. Formule gratuite : Google utilise les conversations pour ses produits.
    'gemini_key' => env('GEMINI_API_KEY'),
    'gemini_model' => env('WHATSAPP_GEMINI_MODEL', 'gemini-3.8-flash'),

    // Claude
    'model' => env('WHATSAPP_CLAUDE_MODEL', 'claude-opus-5-6'),
    'effort' => env('WHATSAPP_CLAUDE_EFFORT', 'low'),     // low | medium | high : low = réponses rapides
    'history' => 40,                                      // derniers messages envoyés à Claude
    // relecture de la nuit : le robot tire des leçons de ses conversations (supprimables dans l'admin central)
    'learn' => [
        'enabled' => (bool) env('WHATSAPP_LEARN', true),
        'at' => env('WHATSAPP_LEARN_AT', '23:40'),
    ],
    'images' => (int) env('WHATSAPP_IMAGES', 3),          // dernières photos du client montrées à l'IA (0 = aucune)

    // Attente avant de répondre, pour regrouper les messages envoyés à la suite (secondes)
    'debounce' => (int) env('WHATSAPP_DEBOUNCE', 6),

    // Temps de frappe « humain » avant chaque message : caractères tapés par seconde (0 = envoi immédiat),
    // entre un minimum et un maximum de secondes par message
    // (une personne tape 4 à 5 caractères par seconde sur un téléphone)
    'typing_cps' => (float) env('WHATSAPP_TYPING_CPS', 5),
    'typing_min' => (float) env('WHATSAPP_TYPING_MIN', 4),
    'typing_max' => (float) env('WHATSAPP_TYPING_MAX', 25),
    // pause entre deux messages (secondes, tirée au hasard dans cet intervalle), comme quelqu'un qui relit avant d'écrire la suite
    'typing_pause' => [(float) env('WHATSAPP_TYPING_PAUSE_MIN', 2), (float) env('WHATSAPP_TYPING_PAUSE_MAX', 6)],

    // Relance du soir des prospects silencieux, dans la fenêtre gratuite de 24 h (aucun modèle payant)
    'follow_up' => [
        'enabled' => (bool) env('WHATSAPP_FOLLOW_UP', true),
        'at' => env('WHATSAPP_FOLLOW_UP_AT', '20:15'),
        'quiet_hours' => (int) env('WHATSAPP_FOLLOW_UP_QUIET_HOURS', 2), // silence minimum du client avant relance
        'max' => (int) env('WHATSAPP_FOLLOW_UP_MAX', 50),
    ],

    // Envois groupés de l'admin central (page « Envois groupés ») : réponses qui retirent un prospect de tous les envois
    'stop_words' => ['stop', 'arrêt', 'arret', 'توقف', 'وقف', 'لا تراسلني', 'لا شكرا', 'non merci'],

    // Quand le propriétaire répond lui-même depuis son téléphone, le robot peut se taire dans cette conversation (heures).
    // 0 = le robot continue de répondre (ses réponses tiennent compte de ce que le propriétaire a écrit).
    'human_pause_hours' => (int) env('WHATSAPP_HUMAN_PAUSE_HOURS', 0),
];
