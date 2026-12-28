<?php

namespace App\Notifications;

use App\Models\Shop;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Rappel au commerçant : son abonnement 01Fidélité arrive à échéance. */
class SubscriptionExpiring extends Notification
{
    public function __construct(public Shop $shop, public int $daysLeft) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->shop;
        $date = $r->expires_at->format('d/m/Y');
        $when = match (true) {
            $this->daysLeft === 0 => "se termine aujourd'hui ({$date})",
            $this->daysLeft === 1 => "se termine demain ({$date})",
            default => "se termine dans {$this->daysLeft} jours, le {$date}",
        };
        $vendor = config('fidelite.vendor_name');

        $mail = (new MailMessage)
            ->subject("01Fidélité : votre abonnement {$when}")
            ->greeting("Bonjour {$notifiable->name},")
            ->line("L'abonnement 01Fidélité de **{$r->name}** (formule {$r->planName()}) {$when}.")
            ->line($r->free_fallback
                ? "Après cette date, votre commerce repassera sur la formule gratuite : les cartes de vos clients restent valables, mais les nouvelles inscriptions seront limitées et les options payantes désactivées. Vos clients et leurs tampons sont conservés."
                : "Après cette date, les cartes de vos clients seront bloquées jusqu'au renouvellement. Vos clients et leurs tampons sont conservés.")
            ->line('Tarifs : Essentiel '.number_format(config('fidelite.plans.essentiel.price'), 0, ',', "\u{00A0}").' DA par an, Pro '.number_format(config('fidelite.plans.pro.price'), 0, ',', "\u{00A0}").' DA par an.')
            ->line("Pour renouveler, contactez {$vendor} :");

        if ($wa = config('fidelite.vendor_whatsapp')) {
            $text = "Bonjour, je souhaite renouveler l'abonnement 01Fidélité de {$r->name} (échéance {$date}).";
            $mail->action('Renouveler sur WhatsApp', 'https://wa.me/'.$wa.'?text='.rawurlencode($text));
        } else {
            $mail->action("Contacter {$vendor}", config('fidelite.vendor_url'));
        }

        return $mail->salutation("L'équipe {$vendor}");
    }
}
