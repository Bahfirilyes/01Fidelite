// Fenêtre de saisie du code commerçant + pavé numérique
document.addEventListener('click', (e) => {
    const open = e.target.closest('[data-open]');
    if (open) {
        const dlg = document.querySelector(open.dataset.open);
        dlg.showModal();
        (dlg.querySelector('[data-first]') || dlg.querySelector('.code'))?.focus();
        return;
    }
    if (e.target.closest('[data-close]')) {
        e.target.closest('dialog').close();
        return;
    }
    const key = e.target.closest('[data-key]');
    if (key) {
        const input = key.closest('form').querySelector('.code');
        input.value = key.dataset.key === '⌫' ? input.value.slice(0, -1) : (input.value + key.dataset.key).slice(0, 4);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }
});

// 4 chiffres saisis : envoi automatique (une seule fois)
document.addEventListener('input', (e) => {
    const input = e.target;
    if (!input.matches('[data-autosubmit]')) return;
    input.value = input.value.replace(/\D/g, '').slice(0, 4);
    if (input.value.length === 4 && !input.form.dataset.sent) {
        // carte à points : le montant doit être saisi avant l'envoi
        if (!input.form.checkValidity()) {
            input.form.reportValidity();
            return;
        }
        input.form.dataset.sent = '1';
        input.form.requestSubmit();
    }
});

// Petite vibration quand un tampon vient d'être ajouté
if (document.querySelector('.stamp.new') && navigator.vibrate) navigator.vibrate([40, 60, 40]);

// Installer la carte sur l'écran d'accueil
const inst = document.querySelector('[data-install]');
if (inst) {
    const q = (s) => inst.querySelector(s);
    const installed = () => {
        q('[data-install-btn]').hidden = true;
        q('[data-install-ios]').hidden = true;
        q('[data-install-android]').hidden = true;
        q('[data-install-done]').hidden = false;
    };
    // Déjà ouverte depuis l'icône : rien à proposer
    if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) inst.hidden = true;
    let prompt = null;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        prompt = e;
        q('[data-install-btn]').hidden = false;
        q('[data-install-android]').hidden = true;
    });
    q('[data-install-btn]').addEventListener('click', async () => {
        if (!prompt) return;
        prompt.prompt();
        const { outcome } = await prompt.userChoice;
        prompt = null;
        if (outcome === 'accepted') installed();
    });
    window.addEventListener('appinstalled', installed);
    // Le service worker rend la carte installable sur Android
    if ('serviceWorker' in navigator && inst.dataset.sw) navigator.serviceWorker.register(inst.dataset.sw).catch(() => {});
}

// Notifications : abonnement du téléphone du client (Web Push)
const box = document.querySelector('[data-push]');
if (box) initPush(box);

async function initPush(box) {
    // notifications pas encore activées : la barre monte en haut de la carte pour être vue ; activées : elle reste en bas
    const home = document.createComment('push');
    box.after(home);
    const top = box.parentElement.querySelector('.loyalty') || box.parentElement.firstElementChild;
    const show = (state) => {
        box.hidden = false;
        box.querySelectorAll('[data-state]').forEach((el) => (el.hidden = el.dataset.state !== state));
        const up = state !== 'on';
        box.classList.toggle('push-top', up);
        if (up && top && top !== box) top.before(box);
        else if (!up) home.before(box);
    };
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (!('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window)) {
        if (ios && !standalone) show('ios');
        return;
    }

    const send = (method, body) => fetch(box.dataset.url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': box.dataset.csrf },
        body: JSON.stringify(body),
    });
    const key = (b64) => {
        const raw = atob((b64 + '='.repeat((4 - (b64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(raw, (c) => c.charCodeAt(0));
    };

    let reg;
    try {
        reg = await navigator.serviceWorker.register(box.dataset.sw);
        await navigator.serviceWorker.ready;
    } catch {
        return;
    }
    let sub = await reg.pushManager.getSubscription();
    if (Notification.permission === 'denied') show('denied');
    else if (sub && Notification.permission === 'granted') {
        show('on');
        send('POST', sub.toJSON()); // garde l'abonnement à jour côté serveur
    } else show('off');

    box.querySelector('[data-push-on]').addEventListener('click', async (e) => {
        e.target.disabled = true;
        try {
            const perm = await Notification.requestPermission();
            if (perm !== 'granted') return show(perm === 'denied' ? 'denied' : 'off');
            sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(box.dataset.key) });
            const res = await send('POST', sub.toJSON());
            if (!res.ok) throw new Error(res.status);
            show('on');
            reg.showNotification(box.dataset.title, { body: box.dataset.welcome, tag: 'welcome' });
        } catch {
            show('off');
        } finally {
            e.target.disabled = false;
        }
    });

    box.querySelector('[data-push-off]').addEventListener('click', async () => {
        if (sub) {
            await send('DELETE', { endpoint: sub.endpoint });
            await sub.unsubscribe();
            sub = null;
        }
        show('off');
    });
}

// Parrainage : partage natif du lien, sinon copie dans le presse-papiers
const ref = document.querySelector('[data-referral]');
if (ref) {
    ref.querySelector('[data-referral-share]')?.addEventListener('click', async () => {
        const { text, url, title } = ref.dataset;
        if (navigator.share) {
            try { await navigator.share({ title, text, url }); } catch (e) { /* partage annulé */ }
            return;
        }
        try {
            await navigator.clipboard.writeText(text);
            const ok = ref.querySelector('[data-referral-copied]');
            ok.hidden = false;
            setTimeout(() => { ok.hidden = true; }, 3000);
        } catch (e) {
            window.prompt('', url);
        }
    });
}

// Un formulaire n'est envoyé qu'une fois (double appui, ou « Confirmer » après l'envoi automatique du code) :
// sinon le 2e envoi arrive après le 1er et affiche une erreur (« tampon déjà ajouté ») alors que tout a marché.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (e.defaultPrevented || form.method.toLowerCase() !== 'post') return;
    if (form.dataset.busy) {
        e.preventDefault();
        return;
    }
    form.dataset.busy = '1';
    setTimeout(() => delete form.dataset.busy, 4000); // formulaire ouvert dans un autre onglet (WhatsApp) : réutilisable ensuite
});
