<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Push;
use Illuminate\Http\Request;

/** Notifications sur le téléphone des clients : message à tous, à un client, rappels automatiques. */
class NotificationController extends Controller
{
    private const PER_CUSTOMER_PER_DAY = 2;

    public function index(Request $request)
    {
        $shop = $request->attributes->get('shop');
        $subscribed = $shop->customers()->reachable();
        $to = $request->filled('to') ? (clone $subscribed)->find($request->integer('to')) : null;

        return view('dashboard.notifications', [
            'subscribers' => (clone $subscribed)->count(),
            'customersCount' => $shop->customers()->count(),
            'to' => $to,
            'broadcastsLeft' => $this->broadcastsLeft($shop),
            'messages' => $shop->pushMessages()->with('customer:id,name')->latest('id')->limit(30)->get(),
            'lastRun' => cache('fidelite.push.last_run'),
            'examples' => $this->examples($shop),
        ]);
    }

    public function send(Request $request)
    {
        $shop = $request->attributes->get('shop');
        abort_unless($shop->canPush(), 403);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:160'],
            'to' => ['nullable', 'integer'],
        ], [], ['body' => 'message']);
        $body = \App\Support\Bidi::auto(trim($data['body']));

        if (! empty($data['to'])) {
            $customer = $shop->customers()->reachable()->findOrFail($data['to'])->setRelation('shop', $shop);
            $today = $shop->pushMessages()->where('customer_id', $customer->id)->where('kind', 'one')->where('created_at', '>=', today())->count();
            if ($today >= self::PER_CUSTOMER_PER_DAY) {
                return back()->withInput()->with('error', __('Vous avez déjà envoyé :n messages à :name aujourd\'hui.', ['n' => self::PER_CUSTOMER_PER_DAY, 'name' => $customer->name]));
            }
            $sent = Push::send($customer, $shop->name, $body);
            $shop->pushMessages()->create(['customer_id' => $customer->id, 'kind' => 'one', 'title' => $shop->name, 'body' => $body, 'sent' => $sent]);

            return $sent
                ? redirect()->route('notifications.index')->with('status', __('Message envoyé à :name.', ['name' => $customer->name]))
                : redirect()->route('notifications.index')->with('error', __(':name n\'a pas pu être joint : ses notifications sont peut-être désactivées.', ['name' => $customer->name]));
        }

        if ($this->broadcastsLeft($shop) <= 0) {
            return back()->withInput()->with('error', __('Vous avez déjà envoyé votre message du jour à tous les clients. Réessayez demain.'));
        }
        $customers = $shop->customers()->reachable()->get()->each->setRelation('shop', $shop);
        if ($customers->isEmpty()) {
            return back()->withInput()->with('error', __('Aucun client n\'a encore activé les notifications.'));
        }
        $sent = Push::send($customers, $shop->name, $body);
        $shop->pushMessages()->create(['kind' => 'all', 'title' => $shop->name, 'body' => $body, 'sent' => $sent]);

        return redirect()->route('notifications.index')->with('status', __('Message envoyé : :n client(s) l\'ont reçu.', ['n' => $sent]));
    }

    public function auto(Request $request)
    {
        $shop = $request->attributes->get('shop');
        abort_unless($shop->allows('push'), 403);
        $shop->update(['push_auto' => $request->boolean('push_auto')]);

        return back()->with('status', __($shop->push_auto ? 'Rappels automatiques activés.' : 'Rappels automatiques désactivés.'));
    }

    /** Textes des rappels automatiques, écrits par le commerçant (vide = texte par défaut). */
    public function texts(Request $request)
    {
        $shop = $request->attributes->get('shop');
        abort_unless($shop->allows('push'), 403);
        $kinds = array_keys(self::KINDS);
        $data = $request->validate([
            'texts' => ['array'],
            'texts.*' => ['array'],
            'texts.*.*' => ['nullable', 'string', 'max:160'],
        ], [], ['texts.*.*' => __('texte')]);

        $texts = [];
        foreach ($kinds as $kind) {
            foreach ($shop->activeLocales() as $l) {
                $v = trim((string) ($data['texts'][$kind][$l] ?? ''));
                // un texte identique au texte par défaut n'est pas enregistré : il suivra les mises à jour
                if ($v !== '' && $v !== Customer::defaultAutoText($kind, $l, $shop->isPoints())) {
                    $texts[$kind][$l] = $v;
                }
            }
        }
        // les langues désactivées gardent leurs textes, pour le jour où elles sont réactivées
        foreach ($shop->push_texts ?? [] as $kind => $byLocale) {
            foreach ($byLocale as $l => $v) {
                if (in_array($kind, $kinds, true) && ! in_array($l, $shop->activeLocales(), true)) {
                    $texts[$kind][$l] = $v;
                }
            }
        }
        $shop->update(['push_texts' => $texts ?: null]);

        return redirect()->to(route('notifications.index').'#textes')->with('status', __('Textes des rappels enregistrés.'));
    }

    private function broadcastsLeft($shop): int
    {
        $max = (int) config('fidelite.push.broadcast_per_day', 1);

        return max(0, $max - $shop->pushMessages()->where('kind', 'all')->where('created_at', '>=', today())->count());
    }

    /** Exemples des rappels automatiques, avec un client fictif. */
    /** Rappels automatiques, dans l'ordre de priorité. */
    private const KINDS = ['ready' => 'Cadeau prêt mais pas récupéré', 'one_left' => 'Plus qu\'un tampon', 'absent' => 'Client absent'];

    private function examples($shop): array
    {
        $demo = (new Customer(['name' => $shop->activeDefaultLocale() === 'ar' ? 'أمال' : 'Amel', 'locale' => $shop->activeDefaultLocale()]))->setRelation('shop', $shop);
        $when = [
            'ready' => __(':n jours après avoir rempli sa carte', ['n' => config('fidelite.push.ready_after_days')]),
            'one_left' => __(':n jours après son avant-dernier tampon', ['n' => config('fidelite.push.one_left_after_days')]),
            'absent' => __('Pas venu depuis :n jours', ['n' => config('fidelite.absent_days')]),
        ];
        $goal = $shop->goal();
        $stamps = ['ready' => $goal, 'one_left' => $goal - $shop->almostLeft(), 'absent' => $shop->isPoints() ? (int) floor($goal * 0.4) : max(1, $goal - 4)];
        if ($shop->isPoints()) {
            $when['one_left'] = __(':n jours après un achat, quand il reste moins de 10 % des points', ['n' => config('fidelite.push.one_left_after_days')]);
        }

        $out = [];
        foreach (self::KINDS as $kind => $title) {
            $demo->{$shop->balanceColumn()} = $stamps[$kind];
            $out[$kind] = [$title, $when[$kind], $demo->autoPushBody($kind)];
        }

        return $out;
    }
}
