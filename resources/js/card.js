// Fenêtre de saisie du code commerçant + pavé numérique
document.addEventListener('click', (e) => {
    const open = e.target.closest('[data-open]');
    if (open) {
        const dlg = document.querySelector(open.dataset.open);
        dlg.showModal();
        dlg.querySelector('.code')?.focus();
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
        input.form.dataset.sent = '1';
        input.form.requestSubmit();
    }
});

// Petite vibration quand un tampon vient d'être ajouté
if (document.querySelector('.stamp.new') && navigator.vibrate) navigator.vibrate([40, 60, 40]);

// Notifications : abonnement du téléphone du client (Web Push)
const box = document.querySelector('[data-push]');
if (box) initPush(box);

async function initPush(box) {
    const show = (state) => {
        box.hidden = false;
        box.querySelectorAll('[data-state]').forEach((el) => (el.hidden = el.dataset.state !== state));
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
