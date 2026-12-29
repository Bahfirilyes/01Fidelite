<?php

namespace App\Support;

/**
 * Navigateur du client pour installer la carte sur l'écran d'accueil.
 * Seul Chrome (Android) propose l'installation directe ; les cartes s'ouvrent pourtant souvent ailleurs :
 * appareil photo Samsung (Samsung Internet), Xiaomi (navigateur Mi), Google Lens (appli Google),
 * Facebook / Instagram / Messenger (navigateur intégré).
 */
class InstallBrowser
{
    /** @return 'ios'|'chrome'|'samsung'|'inapp'|'other'|'desktop' */
    public static function detect(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'ios',
            ! preg_match('/Android/i', $ua) => 'desktop',
            (bool) preg_match('/FBAN|FBAV|FB_IAB|Instagram|Messenger|TikTok|musical_ly|Snapchat|Line\/|GSA\/|; wv\)/i', $ua) => 'inapp',
            (bool) preg_match('/SamsungBrowser/i', $ua) => 'samsung',
            (bool) preg_match('/MiuiBrowser|XiaoMi|OPR\/|OPX\/|EdgA|YaBrowser|UCBrowser|HuaweiBrowser|HeyTapBrowser|VivoBrowser|Firefox|DuckDuckGo|Brave/i', $ua) => 'other',
            (bool) preg_match('/Chrome\/\d+/i', $ua) => 'chrome',
            default => 'other',
        };
    }

    /** Lien Android qui rouvre la même adresse dans Chrome (ou le navigateur par défaut si Chrome est absent). */
    public static function chromeIntent(string $url): string
    {
        $p = parse_url($url);
        $rest = ($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '').($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');

        return 'intent://'.$rest.'#Intent;scheme='.($p['scheme'] ?? 'https').';package=com.android.chrome;S.browser_fallback_url='.rawurlencode($url).';end';
    }
}
