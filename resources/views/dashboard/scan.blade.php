@extends('layouts.app', ['title' => 'Scanner une carte'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">Scanner la carte d'un client</h1>
<p class="mt-1 max-w-2xl text-muted">Le client affiche sa carte : scannez son QR code. Sa fiche s'ouvre dans votre espace, avec le bouton « +1 tampon ».</p>

@unless ($shop->acceptsScan())
    <div class="locked mt-6">Le scan est désactivé : vos clients tamponnent avec votre code. <a class="font-bold underline" href="{{ route('card.edit') }}">Activer le scan</a></div>
@else
<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card p-6">
        <h2 class="font-extrabold text-navy">Avec cette page</h2>
        <p class="mt-1 text-sm text-muted">Fonctionne sur Chrome Android. Autorisez l'accès à la caméra.</p>
        <video id="cam" class="mt-4 hidden aspect-square w-full rounded-xl bg-navy object-cover" playsinline muted></video>
        <button type="button" id="start-scan" class="btn mt-4 w-full">Ouvrir la caméra</button>
        <p id="scan-msg" class="hint" role="status"></p>
    </section>
    <section class="card p-6">
        <h2 class="font-extrabold text-navy">Avec l'appareil photo du téléphone</h2>
        <ol class="mt-3 grid gap-2 text-sm">
            <li>1. Connectez-vous une fois à votre espace sur votre téléphone (cochez « Rester connecté »).</li>
            <li>2. Ouvrez l'appareil photo et visez le QR code de la carte du client.</li>
            <li>3. Touchez le lien : la fiche du client s'ouvre, ajoutez le tampon.</li>
        </ol>
        <p class="mt-4 rounded-xl bg-soft px-4 py-3 text-sm">Fonctionne sur iPhone et Android, sans rien installer.</p>
    </section>
</div>
<script>
document.getElementById('start-scan').addEventListener('click', async (e) => {
    const msg = document.getElementById('scan-msg');
    if (!('BarcodeDetector' in window)) { msg.textContent = "Ce navigateur ne sait pas lire les QR codes : utilisez l'appareil photo du téléphone."; return; }
    try {
        const video = document.getElementById('cam');
        video.srcObject = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        video.classList.remove('hidden'); e.target.hidden = true; await video.play();
        const detector = new BarcodeDetector({ formats: ['qr_code'] });
        const prefix = @json(url('/s/'));
        const tick = async () => {
            const codes = await detector.detect(video).catch(() => []);
            const hit = codes.find((c) => c.rawValue.startsWith(prefix));
            if (hit) { msg.textContent = 'Carte trouvée…'; location.href = hit.rawValue; return; }
            if (codes.length) msg.textContent = "Ce QR code n'est pas une carte de votre commerce.";
            requestAnimationFrame(tick);
        };
        tick();
    } catch (err) { msg.textContent = "Caméra inaccessible : " + err.message; }
});
</script>
@endunless
@endsection
