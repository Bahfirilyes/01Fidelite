{{-- Liaison avec 01Salon (file d'attente et rendez-vous des salons de coiffure) --}}
<section id="salon" class="card grid gap-3 p-5">
    <h2 class="font-extrabold text-navy">{{ __('01Salon : file d\'attente et rendez-vous') }}</h2>
    @if ($shop->salon_linked_at)
        <p class="text-sm">{{ __('Lié au salon « :name » depuis le :date.', ['name' => $shop->salon_name, 'date' => $shop->salon_linked_at->format('d/m/Y')]) }}</p>
        <ul class="list-disc ps-5 text-sm text-muted">
            <li>{{ __('Chaque client servi dans 01Salon reçoit automatiquement un tampon sur sa carte.') }}</li>
            <li>{{ __('Votre affiche QR reste la même : la carte propose aussi « Prendre mon tour » et « Réserver ».') }}</li>
        </ul>
    @else
        <p class="text-sm text-muted">{{ __('Vous utilisez aussi 01Salon pour votre salon de coiffure ? Créez une clé de liaison et collez-la dans 01Salon › Paramètres › Carte de fidélité : un seul QR code pour tout, et un tampon automatique à chaque client servi.') }}</p>
    @endif
    @if ($shop->salon_key)
        <div class="flex flex-wrap items-center gap-2">
            <code class="min-w-0 flex-1 truncate rounded-lg bg-soft px-3 py-2 text-sm" dir="ltr">{{ $shop->salon_key }}</code>
            <button type="button" class="btn btn-sm btn-line" data-copy="{{ $shop->salon_key }}">{{ __('Copier') }}</button>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="post" action="{{ route('salon.key') }}" data-confirm="{{ __('Créer une nouvelle clé ? L\'ancienne liaison sera coupée.') }}">@csrf<button class="btn btn-sm btn-line">{{ __('Nouvelle clé') }}</button></form>
            <form method="post" action="{{ route('salon.key.destroy') }}" data-confirm="{{ __('Supprimer la liaison avec 01Salon ?') }}">@csrf @method('delete')<button class="btn btn-sm btn-danger">{{ __('Supprimer la liaison') }}</button></form>
        </div>
    @else
        <form method="post" action="{{ route('salon.key') }}">@csrf<button class="btn btn-sm">{{ __('Créer une clé de liaison') }}</button></form>
    @endif
</section>
