<?php

namespace App\Support;

/**
 * Navigateur du client pour installer la carte sur l'écran d'accueil.
 *
 * Android : seul Chrome (et les navigateurs Chromium récents) propose l'installation directe. Les cartes s'ouvrent
 * pourtant souvent ailleurs : appareil photo Samsung (Samsung Internet), Xiaomi (navigateur Mi), Huawei,
 * Google Lens (appli Google), Facebook / Instagram / Messenger / Snapchat (navigateur intégré).
 * iPhone : Safari (toutes versions) ; Chrome, Firefox, Edge… seulement depuis iOS 16.4 ; jamais dans Facebook,
 * Instagram ou l'appli Google : il faut ouvrir la carte dans Safari.
 */
class InstallBrowser
{
    /** @return 'ios'|'ios-other'|'ios-safari-only'|'ios-inapp'|'chrome'|'samsung'|'inapp'|'other'|'desktop' */
    public static function detect(string $ua): string
    {
        if (preg_match('/iPhone|iPad|iPod/i', $ua)) {
            return match (true) {
                (bool) preg_match('/FBAN|FBAV|FBIOS|Instagram|Messenger|GSA\/|Line\/|Snapchat|TikTok|musical_ly/i', $ua) => 'ios-inapp',
                (bool) preg_match('/CriOS|FxiOS|EdgiOS|OPiOS|OPT\/|YaBrowser|DuckDuckGo/i', $ua) => self::iosAtLeast($ua, 16, 4) ? 'ios-other' : 'ios-safari-only',
                default => 'ios',
            };
        }

        return match (true) {
            ! preg_match('/Android/i', $ua) => 'desktop',
            (bool) preg_match('/FBAN|FBAV|FB_IAB|Instagram|Messenger|TikTok|musical_ly|Snapchat|Line\/|GSA\/|; wv\)/i', $ua) => 'inapp',
            (bool) preg_match('/SamsungBrowser/i', $ua) => 'samsung',
            (bool) preg_match('/MiuiBrowser|XiaoMi|OPR\/|OPX\/|EdgA|YaBrowser|UCBrowser|HuaweiBrowser|HeyTapBrowser|VivoBrowser|Firefox|DuckDuckGo|Brave/i', $ua) => 'other',
            (bool) preg_match('/Chrome\/\d+/i', $ua) => 'chrome',
            default => 'other',
        };
    }

    public static function isIos(string $kind): bool
    {
        return str_starts_with($kind, 'ios');
    }

    /** Lien Android qui rouvre la même adresse dans Chrome (ou dans le navigateur par défaut si Chrome est absent). */
    public static function chromeIntent(string $url): string
    {
        $p = parse_url($url);
        $rest = ($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '').($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');

        return 'intent://'.$rest.'#Intent;scheme='.($p['scheme'] ?? 'https').';package=com.android.chrome;S.browser_fallback_url='.rawurlencode($url).';end';
    }

    /** Lien iPhone qui ouvre la même adresse dans Safari (iOS 17 et plus ; sinon « copier le lien »). */
    public static function safariLink(string $url): string
    {
        return 'x-safari-'.$url;
    }

    private static function iosAtLeast(string $ua, int $major, int $minor): bool
    {
        if (! preg_match('/OS (\d+)[_.](\d+)/', $ua, $m)) {
            return true;
        }

        return (int) $m[1] > $major || ((int) $m[1] === $major && (int) $m[2] >= $minor);
    }
}
