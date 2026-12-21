<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\WalletDevice;
use App\Services\Wallet\AppleWallet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Service web Apple Wallet (spécification PassKit « Wallet web service ») :
 * l'iPhone enregistre la carte, demande les cartes modifiées et télécharge leur nouvelle version.
 */
class AppleWalletServiceController extends Controller
{
    /** POST v1/devices/{device}/registrations/{passType}/{serial} */
    public function register(Request $request, string $device, string $passType, string $serial)
    {
        $customer = $this->authorized($request, $passType, $serial);
        $token = (string) $request->input('pushToken');
        abort_if($token === '' || strlen($token) > 100 || strlen($device) > 64, 400);

        $existing = WalletDevice::where('device_id', $device)->where('customer_id', $customer->id)->first();
        WalletDevice::updateOrCreate(['device_id' => $device, 'customer_id' => $customer->id], ['push_token' => $token]);

        return response('', $existing ? 200 : 201);
    }

    /** DELETE v1/devices/{device}/registrations/{passType}/{serial} */
    public function unregister(Request $request, string $device, string $passType, string $serial)
    {
        $customer = $this->authorized($request, $passType, $serial);
        WalletDevice::where('device_id', $device)->where('customer_id', $customer->id)->delete();

        return response('', 200);
    }

    /** GET v1/devices/{device}/registrations/{passType}?passesUpdatedSince=… : cartes modifiées depuis. */
    public function updated(Request $request, string $device, string $passType)
    {
        abort_unless($passType === config('fidelite.wallet.apple.pass_type_id'), 404);
        $since = $request->query('passesUpdatedSince');
        $customers = Customer::whereIn('id', WalletDevice::where('device_id', $device)->pluck('customer_id'))
            ->when(is_numeric($since), fn ($q) => $q->where('wallet_updated_at', '>', Carbon::createFromTimestamp((int) $since, config('app.timezone'))))
            ->get(['id', 'wallet_updated_at']);
        if ($customers->isEmpty()) {
            return response('', 204);
        }

        return response()->json([
            'serialNumbers' => $customers->map(fn ($c) => AppleWallet::serial($c))->values(),
            'lastUpdated' => (string) ($customers->max(fn ($c) => $c->wallet_updated_at?->timestamp) ?? now()->timestamp),
        ]);
    }

    /** GET v1/passes/{passType}/{serial} : dernière version de la carte. */
    public function pass(Request $request, string $passType, string $serial)
    {
        $customer = $this->authorized($request, $passType, $serial);
        $modified = $customer->wallet_updated_at ?? $customer->updated_at;
        if ($since = $request->header('If-Modified-Since')) {
            try {
                if ($modified && $modified->timestamp <= Carbon::parse($since)->timestamp) {
                    return response('', 304);
                }
            } catch (\Throwable) {
                // en-tête illisible : on renvoie la carte
            }
        }

        return response(AppleWallet::pkpass($customer), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Last-Modified' => $modified?->toRfc7231String() ?? now()->toRfc7231String(),
        ]);
    }

    /** POST v1/log : erreurs remontées par les iPhone. */
    public function log(Request $request)
    {
        foreach ((array) $request->input('logs', []) as $line) {
            logger()->info('Apple Wallet (appareil) : '.mb_substr((string) $line, 0, 500));
        }

        return response('', 200);
    }

    /** Carte demandée, avec le jeton « ApplePass <jeton> » qu'elle contient. */
    private function authorized(Request $request, string $passType, string $serial): Customer
    {
        abort_unless($passType === config('fidelite.wallet.apple.pass_type_id'), 404);
        $customer = AppleWallet::customerFromSerial($serial);
        abort_unless($customer, 404);
        $token = preg_replace('/^ApplePass\s+/', '', (string) $request->header('Authorization'));
        abort_unless($customer->wallet_auth && hash_equals($customer->wallet_auth, (string) $token), 401);

        return $customer;
    }
}
