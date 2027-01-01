<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Shop;
use App\Services\SalonCard;
use App\Support\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bloc « Salon » de la carte (commerce lié à 01Salon) : état du salon, prendre son tour en une touche,
 * réserver, annuler. Les réponses sont en JSON pour la carte (card.js).
 */
class CardSalonController extends Controller
{
    public function __construct(private SalonCard $salon) {}

    public function state(Request $request, Shop $shop, string $token): JsonResponse
    {
        $customer = $this->customer($request, $shop, $token);
        if (! $customer->phone) {
            return response()->json(['need_phone' => true]);
        }

        return $this->answer($this->salon->state($customer));
    }

    /** Client inscrit sans numéro : il l'ajoute pour prendre son tour (et recevoir ses tampons du salon). */
    public function phone(Request $request, Shop $shop, string $token): JsonResponse
    {
        $customer = $this->customer($request, $shop, $token);
        $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $phone = WhatsApp::normalize($request->input('phone'));
        if (! $phone || strlen($phone) < 9) {
            return response()->json(['message' => __('card.phone_invalid')], 422);
        }
        if ($shop->customers()->where('phone', $phone)->whereKeyNot($customer->id)->exists()) {
            return response()->json(['message' => __('card.phone_taken')], 422);
        }
        $customer->forceFill(['phone' => $phone])->saveQuietly();

        return $this->answer($this->salon->state($customer));
    }

    public function takeTicket(Request $request, Shop $shop, string $token): JsonResponse
    {
        $customer = $this->withPhone($request, $shop, $token);
        $data = $request->validate(['service_id' => ['nullable', 'integer']]);

        return $this->answer($this->salon->takeTicket($customer, $data['service_id'] ?? null));
    }

    public function cancelTicket(Request $request, Shop $shop, string $token): JsonResponse
    {
        return $this->answer($this->salon->cancelTicket($this->withPhone($request, $shop, $token)));
    }

    public function slots(Request $request, Shop $shop, string $token): JsonResponse
    {
        $customer = $this->withPhone($request, $shop, $token);
        $data = $request->validate([
            'service' => ['required', 'integer'],
            'staff' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        return $this->answer($this->salon->slots($customer, array_filter($data)));
    }

    public function book(Request $request, Shop $shop, string $token): JsonResponse
    {
        $customer = $this->withPhone($request, $shop, $token);
        $data = $request->validate([
            'service' => ['required', 'integer'],
            'staff' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:190'],
        ]);

        return $this->answer($this->salon->book($customer, array_filter($data, fn ($v) => $v !== null && $v !== '')));
    }

    public function cancelBooking(Request $request, Shop $shop, string $token, int $booking): JsonResponse
    {
        return $this->answer($this->salon->cancelBooking($this->withPhone($request, $shop, $token), $booking));
    }

    /** Réponse du salon traduite pour la carte : données, ou message d'erreur dans la langue du client. */
    private function answer(array $res): JsonResponse
    {
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return response()->json($res['data']);
        }
        $message = match (true) {
            $res['status'] === 409 && ($res['data']['error'] ?? null) === 'full' => __('card.salon_full'),
            $res['status'] === 409 => __('card.salon_closed'),
            $res['status'] === 422 => collect($res['data']['errors'] ?? [])->flatten()->first() ?? __('card.salon_error'),
            default => __('card.salon_error'),
        };

        return response()->json(['message' => $message], $res['status'] === 0 || $res['status'] >= 500 ? 503 : ($res['status'] === 422 ? 422 : 409));
    }

    private function withPhone(Request $request, Shop $shop, string $token): Customer
    {
        $customer = $this->customer($request, $shop, $token);
        abort_unless($customer->phone, 422, __('card.salon_need_phone'));

        return $customer;
    }

    private function customer(Request $request, Shop $shop, string $token): Customer
    {
        abort_unless($shop->isOnline() && $shop->salonLinked(), 404);
        $customer = $shop->customers()->where('token', $token)->firstOrFail()->setRelation('shop', $shop);
        $locales = $shop->activeLocales();
        $wanted = $request->query('lang', $request->cookie('fl_lang', $customer->locale));
        app()->setLocale(in_array($wanted, $locales, true) ? $wanted : $shop->activeDefaultLocale());

        return $customer;
    }
}
