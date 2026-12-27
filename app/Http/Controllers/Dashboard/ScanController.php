<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;

/** Le commerçant scanne le QR de la carte du client : la page s'ouvre dans son espace. */
class ScanController extends Controller
{
    public function index()
    {
        return view('dashboard.scan');
    }

    public function show(Request $request, string $token)
    {
        $customer = $this->find($request, $token);

        return view('dashboard.scan-customer', ['customer' => $customer, 'nextAt' => $customer->nextStampAt()]);
    }

    public function stamp(Request $request, string $token)
    {
        $customer = $this->find($request, $token);
        $shop = $customer->shop;
        if (! $shop->isPoints() && $customer->rewardReady()) {
            return back()->with('error', 'Carte pleine : remettez le cadeau.');
        }
        if ($customer->nextStampAt() && ! $request->boolean('force')) {
            return back()->with('error', 'Un passage a déjà été enregistré à '.$customer->last_stamp_at->format('H:i').'. Cochez « Ajouter quand même » si c\'est une nouvelle visite.');
        }
        if ($shop->isPoints()) {
            return back()->with(...PurchaseInput::apply($request, $customer, 'scan'));
        }
        $customer->addStamp('scan');

        return back()->with('status', $customer->rewardReady()
            ? "Tampon ajouté : la carte de {$customer->name} est pleine, son cadeau est prêt !"
            : "Tampon ajouté pour {$customer->name} ({$customer->stamps}/{$customer->shop->stamps_required}).");
    }

    public function redeem(Request $request, string $token)
    {
        $customer = $this->find($request, $token);
        abort_unless($customer->rewardReady(), 422);
        $customer->redeem('scan');

        return back()->with('status', "Cadeau remis à {$customer->name}.");
    }

    private function find(Request $request, string $token): Customer
    {
        $shop = $request->attributes->get('shop');
        abort_if($shop->isLocked(), 403, 'Votre essai ou votre abonnement est terminé : renouvelez-le pour continuer à donner des tampons.');
        abort_unless($shop->acceptsScan(), 403, 'Le scan est désactivé : activez-le dans « Ma carte de fidélité ».');

        return $shop->customers()->where('token', $token)->firstOrFail()->setRelation('shop', $shop);
    }
}
