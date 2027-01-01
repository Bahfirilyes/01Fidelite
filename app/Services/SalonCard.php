<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Carte d'un commerce lié à 01Salon : la file et les rendez-vous du salon, lus et pris depuis la carte du client
 * (API « carte » de 01Salon, authentifiée par la clé de liaison ; le client est reconnu par son numéro).
 */
class SalonCard
{
    /**
     * @return array{status: int, data: array}  status 0 : salon injoignable
     */
    public function call(Shop $shop, string $method, string $path, array $data = []): array
    {
        $base = $shop->salonApi();
        if (! $shop->salonLinked() || ! $base) {
            return ['status' => 404, 'data' => []];
        }
        try {
            $res = Http::acceptJson()->timeout(8)->withToken($shop->salon_key)->{$method}($base.$path, $data);
        } catch (Throwable $e) {
            report($e);

            return ['status' => 0, 'data' => []];
        }

        return ['status' => $res->status(), 'data' => (array) $res->json()];
    }

    public function state(Customer $customer): array
    {
        return $this->call($customer->shop, 'get', '', ['phone' => $customer->phone]);
    }

    public function takeTicket(Customer $customer, ?int $serviceId): array
    {
        return $this->call($customer->shop, 'post', '/ticket', array_filter([
            'name' => $customer->name, 'phone' => $customer->phone, 'service_id' => $serviceId, 'locale' => app()->getLocale(),
        ]));
    }

    public function cancelTicket(Customer $customer): array
    {
        return $this->call($customer->shop, 'post', '/ticket/cancel', ['phone' => $customer->phone]);
    }

    public function slots(Customer $customer, array $query): array
    {
        return $this->call($customer->shop, 'get', '/slots', $query);
    }

    public function book(Customer $customer, array $data): array
    {
        return $this->call($customer->shop, 'post', '/bookings', $data + [
            'name' => $customer->name, 'phone' => $customer->phone, 'locale' => app()->getLocale(),
        ]);
    }

    public function cancelBooking(Customer $customer, int $booking): array
    {
        return $this->call($customer->shop, 'post', "/bookings/$booking/cancel", ['phone' => $customer->phone]);
    }
}
