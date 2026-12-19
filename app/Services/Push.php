<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PushSubscription;
use GuzzleHttp\Client;
use Illuminate\Support\Collection;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Envoi des notifications Web Push sur le téléphone des clients.
 * Les abonnements refusés ou expirés (404 / 410) sont supprimés.
 */
class Push
{
    public static function configured(): bool
    {
        return filled(config('fidelite.push.public_key')) && filled(config('fidelite.push.private_key'));
    }

    /**
     * Envoie le même message à plusieurs clients.
     *
     * @param  Collection<int, Customer>|Customer  $customers  (relation shop chargée)
     * @return int nombre de clients qui ont reçu le message sur au moins un appareil
     */
    public static function send(Collection|Customer $customers, string $title, string $body): int
    {
        if (! self::configured()) {
            return 0;
        }
        $customers = $customers instanceof Customer ? collect([$customers]) : $customers;
        $byId = $customers->keyBy('id');
        $subs = PushSubscription::whereIn('customer_id', $byId->keys())->get();
        if ($subs->isEmpty()) {
            return 0;
        }

        $push = new WebPush(['VAPID' => [
            'subject' => config('fidelite.push.subject'),
            'publicKey' => config('fidelite.push.public_key'),
            'privateKey' => config('fidelite.push.private_key'),
        ]], ['TTL' => 86400, 'urgency' => 'normal'], new Client(array_filter([
            'timeout' => 15,
            'connect_timeout' => 8,
            // serveurs sans IPv6 fonctionnel : forcer l'IPv4 (PUSH_FORCE_IPV4=true)
            'force_ip_resolve' => config('fidelite.push.force_ipv4') ? 'v4' : null,
        ])));
        $push->setReuseVAPIDHeaders(true);

        $owner = [];
        foreach ($subs as $sub) {
            $customer = $byId[$sub->customer_id];
            $shop = $customer->shop;
            $owner[$sub->endpoint] = $sub;
            $push->queueNotification(
                Subscription::create(['endpoint' => $sub->endpoint, 'keys' => ['p256dh' => $sub->p256dh, 'auth' => $sub->auth]]),
                json_encode([
                    'title' => $title,
                    'body' => $body,
                    'url' => $customer->cardUrl(),
                    'icon' => $shop->logoUrl() ?? asset('img/apple-touch-icon.png'),
                    'tag' => 'fid-'.$shop->id,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            );
        }

        $reached = [];
        try {
            foreach ($push->flush() as $report) {
                $sub = $owner[$report->getEndpoint()] ?? null;
                if (! $sub) {
                    continue;
                }
                if ($report->isSuccess()) {
                    $reached[$sub->customer_id] = true;
                } elseif ($report->isSubscriptionExpired()) {
                    $sub->delete();
                } else {
                    logger()->warning('Notification non envoyée', ['customer' => $sub->customer_id, 'reason' => $report->getReason()]);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return count($reached);
    }
}
