import './card-salon.js';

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
    const hide = (s, h = true) => q(s)?.toggleAttribute('hidden', h);
    // journal du serveur : où l'installation bloque (navigateur, refus…), sans avoir le téléphone en main
    const note = (step) => fetch(inst.dataset.log, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': inst.dataset.csrf },
        body: JSON.stringify({ step, browser: inst.dataset.browser }),
    }).catch(() => {});
    const installed = () => {
        ['[data-install-btn]', '[data-install-wait]', '[data-install-android]', '[data-install-ios]', '[data-install-chrome]', '[data-install-safari]', '[data-install-pending]'].forEach((s) => hide(s));
        hide('[data-install-done]', false);
    };
    // Déjà ouverte depuis l'icône : rien à proposer
    if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) inst.hidden = true;

    let prompt = null;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        prompt = e;
        hide('[data-install-android]'); // l'installation directe est de nouveau possible
    });
    window.addEventListener('appinstalled', () => { note('installed'); installed(); });

    const ask = async () => {
        const p = prompt;
        prompt = null;
        p.prompt();
        const { outcome } = await p.userChoice;
        note('prompt-' + outcome);
        if (outcome === 'accepted') {
            // l'icône peut mettre quelques secondes à apparaître (Android prépare l'appli)
            ['[data-install-btn]', '[data-install-android]'].forEach((s) => hide(s));
            hide('[data-install-pending]', false);
        }
    };
    const showSteps = () => {
        hide('[data-install-wait]');
        const help = q('[data-install-android]');
        if (!help) return;
        help.hidden = false;
        help.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    q('[data-install-btn]')?.addEventListener('click', async () => {
        if (prompt) return ask();
        // Chrome propose l'installation quelques secondes après l'ouverture de la page : on l'attend un peu
        // (le clic reste valable environ 5 secondes pour ouvrir la fenêtre d'installation)
        hide('[data-install-wait]', false);
        for (let i = 0; i < 12 && !prompt; i++) await new Promise((r) => setTimeout(r, 250));
        hide('[data-install-wait]');
        if (prompt) return ask();
        note('no-prompt');
        showSteps();
    });
    q('[data-install-open-chrome]')?.addEventListener('click', () => note('open-chrome'));
    q('[data-install-open-safari]')?.addEventListener('click', () => note('open-safari'));
    inst.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(b.dataset.copy);
        } catch {
            window.prompt('', b.dataset.copy);
            return;
        }
        b.textContent = b.dataset.copied;
        note('copy-link');
    }));
    // Le service worker rend la carte installable (et lisible sans réseau)
    if ('serviceWorker' in navigator && inst.dataset.sw) navigator.serviceWorker.register(inst.dataset.sw, { scope: inst.dataset.scope }).catch(() => {});
}

// Notifications : abonnement du téléphone du client (Web Push)
const box = document.querySelector('[data-push]');
if (box) initPush(box);

async function initPush(box) {
    // notifications pas encore activées : la barre monte en haut de la carte pour être vue ; activées : elle reste en bas
    const home = document.createComment('push');
    box.after(home);
    const top = box.parentElement.querySelector('.loyalty') || box.parentElement.firstElementChild;
    // warn : message affiché sous le bouton (refus ou échec), le bouton reste là pour réessayer
    const show = (state, warn = null) => {
        box.hidden = false;
        box.querySelectorAll('[data-state]').forEach((el) => (el.hidden = el.dataset.state !== state && el.dataset.state !== warn));
        const up = state !== 'on';
        box.classList.toggle('push-top', up);
        if (up && top && top !== box) top.before(box);
        else if (!up) home.before(box);
    };
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    // navigateur intégré (Facebook, Instagram, Messenger, TikTok… ou WebView) : il refuse toujours les notifications
    const inapp = /FBAN|FBAV|FB_IAB|FBIOS|Instagram|Messenger|TikTok|musical_ly|Snapchat|Line\/|; wv\)/i.test(navigator.userAgent);
    if (!('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window)) {
        if (ios && !standalone) show('ios');
        return;
    }

    const json = (method, url, body) => fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': box.dataset.csrf },
        body: JSON.stringify(body),
    });
    const send = (method, body) => json(method, box.dataset.url, body);
    // échec : noté dans le journal du serveur (cause visible sans avoir le téléphone en main)
    const log = (step, err) => json('POST', box.dataset.log, { step, error: String((err && (err.name + ': ' + err.message)) || err), standalone }).catch(() => {});
    // « refusé » par le téléphone : la cause n'est pas toujours un blocage dans le navigateur
    // (navigateur de Facebook/Instagram, appli installée dont les notifications sont coupées dans Android,
    // notifications de Chrome coupées dans Android, navigation privée, ou demande refusée plusieurs fois)
    const denied = (where, before) => {
        log('denied-' + where, 'permission=' + Notification.permission + ' avant=' + before + (inapp ? ' inapp' : ''));
        show(inapp ? 'inapp' : (standalone ? 'denied-app' : 'denied'));
    };
    const key = (b64) => {
        const raw = atob((b64 + '='.repeat((4 - (b64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(raw, (c) => c.charCodeAt(0));
    };

    // le service worker s'enregistre en fond ; le bouton marche tout de suite et l'attend si besoin.
    // Un service worker PAR CARTE (périmètre = lien de la carte) : chaque carte a son propre abonnement,
    // séparé de l'appli commerçant et des autres cartes du même téléphone (désactiver l'une ne coupe pas l'autre).
    const ready = navigator.serviceWorker.register(box.dataset.sw, { scope: box.dataset.scope }).then(() => navigator.serviceWorker.ready);
    ready.catch((err) => log('register', err));
    let sub = null;

    const btn = box.querySelector('[data-push-on]');
    btn.addEventListener('click', async () => {
        btn.disabled = true;
        let step = 'permission';
        try {
            // demandée en premier, directement au clic (sinon le téléphone peut ignorer la demande)
            const before = Notification.permission;
            const perm = await Notification.requestPermission();
            if (perm === 'denied') return denied('click', before);
            if (perm !== 'granted') return show('off', 'dismissed');
            step = 'service-worker';
            const reg = await Promise.race([ready, new Promise((_, no) => setTimeout(() => no(new Error('timeout')), 15000))]);
            step = 'subscribe';
            const opts = { userVisibleOnly: true, applicationServerKey: key(box.dataset.key) };
            try {
                sub = await reg.pushManager.subscribe(opts);
            } catch (err) {
                // ancien abonnement fait avec une autre clé : on le retire puis on recommence
                const old = await reg.pushManager.getSubscription();
                if (!old) throw err;
                await old.unsubscribe();
                sub = await reg.pushManager.subscribe(opts);
            }
            step = 'save';
            const res = await send('POST', sub.toJSON());
            if (!res.ok) throw new Error('HTTP ' + res.status);
            show('on');
            dropShared(reg).catch(() => {});
            reg.showNotification(box.dataset.title, { body: box.dataset.welcome, tag: 'welcome' }).catch(() => {});
        } catch (err) {
            log(step, err);
            show('off', 'error');
        } finally {
            btn.disabled = false;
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

    // état de départ
    // retour sur la page après avoir changé les réglages : on revérifie sans recharger
    box.querySelectorAll('[data-push-retry]').forEach((b) => b.addEventListener('click', () => location.reload()));
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && Notification.permission !== 'denied' && !box.querySelector('[data-state="on"]:not([hidden])')
            && box.querySelector('[data-state^="denied"]:not([hidden]), [data-state="inapp"]:not([hidden])')) location.reload();
    });
    if (Notification.permission === 'denied') return denied('start', 'denied');
    show('off');
    try {
        const reg = await ready;
        sub = await reg.pushManager.getSubscription();
        if (!sub && Notification.permission === 'granted') {
            // déjà autorisé sur ce téléphone (ancienne version, ou autre carte) : abonnement propre à cette carte, sans rien demander
            sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(box.dataset.key) });
        }
        if (sub && Notification.permission === 'granted') {
            const res = await send('POST', sub.toJSON()); // garde l'abonnement à jour côté serveur
            if (res.ok) show('on');
            await dropShared(reg);
        }
    } catch (err) {
        log('start', err);
    }

    // ancienne version : un seul service worker pour tout le site, partagé avec l'appli commerçant.
    // Une fois cette carte abonnée à part, l'ancien abonnement est retiré (sinon messages en double).
    async function dropShared(own) {
        const root = new URL('.', box.dataset.sw).href;
        const old = (await navigator.serviceWorker.getRegistrations()).find((r) => r.scope === root && r !== own);
        if (!old) return;
        const oldSub = await old.pushManager.getSubscription();
        if (oldSub) {
            await send('DELETE', { endpoint: oldSub.endpoint }).catch(() => {});
            await oldSub.unsubscribe().catch(() => {});
        }
        await old.unregister().catch(() => {});
    }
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
