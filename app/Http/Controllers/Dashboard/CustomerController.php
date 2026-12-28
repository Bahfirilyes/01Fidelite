<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\WhatsApp;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    private const FILTERS = ['all', 'ready', 'relaunch'];

    public function index(Request $request)
    {
        $shop = $request->attributes->get('shop');
        $filter = in_array($request->query('f'), self::FILTERS, true) ? $request->query('f') : 'all';
        if ($filter === 'relaunch' && ! $shop->allows('relaunch')) {
            $filter = 'all';
        }
        $absent = now()->subDays(config('fidelite.absent_days', 21));

        $scopes = [
            'all' => fn ($q) => $q,
            'ready' => fn ($q) => $q->where($shop->balanceColumn(), '>=', $shop->goal()),
            // à relancer : cadeau prêt, à un tampon du cadeau, ou absent ; pas déjà relancé cette semaine
            'relaunch' => fn ($q) => $q->whereNotNull('phone')
                ->where(fn ($w) => $w->where('last_relaunch_at', '<', now()->subDays(7))->orWhereNull('last_relaunch_at'))
                ->where(fn ($w) => $w->where($shop->balanceColumn(), '>=', $shop->goal() - $shop->almostLeft())
                    ->orWhere(fn ($a) => $a->whereNotNull('last_stamp_at')->where('last_stamp_at', '<', $absent))
                    ->orWhere(fn ($a) => $a->whereNull('last_stamp_at')->where('created_at', '<', $absent))),
        ];
        $counts = collect($scopes)->map(fn ($s) => $s($shop->customers())->count());

        $customers = $shop->customers()
            ->tap($scopes[$filter])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->q.'%')
                ->when(preg_replace('/\D/', '', $request->q), fn ($p, $digits) => $p->orWhere('phone', 'like', '%'.$digits.'%'))))
            ->withExists('pushSubscriptions as has_push')
            ->with('referrer:id,name')
            ->withCount(['referrals as friends' => fn ($q) => $q->whereNotNull('referral_rewarded_at')])
            ->orderByRaw('last_stamp_at is null, last_stamp_at desc')->latest('id')
            ->paginate(30)->withQueryString();
        $customers->each(fn ($c) => $c->setRelation('shop', $shop));

        return view('dashboard.customers', compact('customers', 'counts', 'filter'));
    }

    public function stamp(Request $request, Customer $customer)
    {
        $customer = $this->own($request, $customer);
        if ($customer->shop->isPoints()) {
            return back()->with(...PurchaseInput::apply($request, $customer, 'manual'));
        }
        if ($customer->rewardReady()) {
            return back()->with('error', __('La carte de :name est pleine : remettez d\'abord le cadeau.', ['name' => $customer->name]));
        }
        $customer->addStamp('manual');

        return back()->with('status', __('Tampon ajouté pour :name (:n/:total).', ['name' => $customer->name, 'n' => $customer->stamps, 'total' => $customer->shop->stamps_required]));
    }

    public function redeem(Request $request, Customer $customer)
    {
        $customer = $this->own($request, $customer);
        abort_unless($customer->rewardReady(), 422);
        $customer->redeem('manual');

        return back()->with('status', __('Cadeau remis à :name. Sa nouvelle carte commence.', ['name' => $customer->name]));
    }

    /** Ouvre WhatsApp avec un message prêt à envoyer, et note la relance. */
    public function relaunch(Request $request, Customer $customer)
    {
        $customer = $this->own($request, $customer);
        $shop = $customer->shop;
        abort_unless($shop->allows('relaunch') && $customer->phone, 403);

        $reward = $shop->tr('reward', $customer->locale ?: $shop->activeDefaultLocale());
        $text = match ($customer->relaunchReason()) {
            'ready' => "Bonjour {$customer->name}, votre carte de fidélité {$shop->name} est pleine : votre cadeau ({$reward}) vous attend ! À bientôt.",
            'one_left' => $shop->isPoints()
                ? "Bonjour {$customer->name}, plus que ".number_format($customer->amountLeft(), 0, ',', "\u{00A0}")." DA d'achats chez {$shop->name} avant votre cadeau ({$reward}). À très vite !"
                : "Bonjour {$customer->name}, plus qu'un tampon sur votre carte {$shop->name} avant votre cadeau ({$reward}). À très vite !",
            default => "Bonjour {$customer->name}, ça fait longtemps ! Votre carte de fidélité {$shop->name} vous attend ({$customer->balance()}/{$shop->goal()} ".($shop->isPoints() ? 'points' : 'tampons')."). À bientôt !",
        };
        $text .= "\n".$customer->cardUrl();
        $customer->forceFill(['last_relaunch_at' => now()])->saveQuietly();

        return redirect()->away(WhatsApp::link($customer->phone, $text));
    }

    public function destroy(Request $request, Customer $customer)
    {
        $customer = $this->own($request, $customer);
        $customer->delete();

        return back()->with('status', __('Carte de :name supprimée.', ['name' => $customer->name]));
    }

    private function own(Request $request, Customer $customer): Customer
    {
        $shop = $request->attributes->get('shop');
        abort_unless($customer->shop_id === $shop->id, 404);
        abort_if($shop->isLocked(), 403, __('Votre essai ou votre abonnement est terminé : renouvelez-le pour continuer à donner des tampons.'));

        return $customer->setRelation('shop', $shop);
    }
}
