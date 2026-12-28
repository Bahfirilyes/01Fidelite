// Confirmation avant suppression : <form data-confirm="Texte">
document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !window.confirm(msg)) e.preventDefault();
});

// Aperçu d'une image choisie : <input type="file" data-preview="#id-img">
document.addEventListener('change', (e) => {
    const input = e.target;
    if (!input.matches('input[type=file][data-preview]') || !input.files[0]) return;
    const img = document.querySelector(input.dataset.preview);
    if (img) {
        img.src = URL.createObjectURL(input.files[0]);
        img.hidden = false;
    }
});

// Menu latéral sur mobile
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-toggle-nav]');
    if (btn) document.getElementById('side').classList.toggle('max-lg:hidden');
});

// Textes traduits (window.I18N, dans la langue de l'espace) : tr('cle', { n: 3 }) remplace :n
const tr = (key, vars = {}) => Object.entries(vars).reduce((s, [k, v]) => s.split(':' + k).join(v), (window.I18N || {})[key] || key);

// Copier un lien : <button data-copy="texte">
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    await navigator.clipboard.writeText(btn.dataset.copy);
    const old = btn.textContent;
    btn.textContent = tr('copied');
    setTimeout(() => (btn.textContent = old), 1500);
});

// Compteur de caractères : <textarea data-count="#id">
const counted = (el) => { const out = document.querySelector(el.dataset.count); if (out) { out.dir = 'ltr'; out.style.whiteSpace = 'nowrap'; out.textContent = `${el.value.length}/${el.maxLength}`; } };
document.querySelectorAll('[data-count]').forEach(counted);
document.addEventListener('input', (e) => { if (e.target.matches('[data-count]')) counted(e.target); });

// Aperçu de la carte dans « Ma carte de fidélité » : nombre de tampons + image choisie
const stampPreview = document.querySelector('[data-stamp-preview]');
if (stampPreview) {
    const count = document.getElementById('stamps_required');
    const render = () => {
        const n = Number(count.value);
        const icon = document.querySelector('[data-stamp-icon]:checked')?.value || 'check';
        const done = Math.max(1, Math.round((n - 1) * 0.6));
        stampPreview.style.gridTemplateColumns = `repeat(${n <= 6 ? n : (n % 4 === 0 && n < 10 ? 4 : 5)}, minmax(0, 1fr))`;
        stampPreview.replaceChildren(...Array.from({ length: n }, (_, k) => {
            const i = k + 1;
            const el = document.createElement('span');
            el.className = 'grid aspect-square place-items-center overflow-hidden rounded-full text-xs font-bold';
            if (i === n) {
                el.classList.add('border-2', 'border-white/60');
                el.append(document.getElementById('stamp-gift').content.cloneNode(true));
            } else if (i <= done) {
                el.classList.add('bg-white', 'shadow');
                el.style.color = 'var(--shop)';
                el.append(document.getElementById(`stamp-${icon}`).content.cloneNode(true));
            } else {
                el.classList.add('border-2', 'border-dashed', 'border-white/55', 'text-white/75');
                el.textContent = i;
            }
            return el;
        }));
        stampPreview.nextElementSibling.textContent = tr('stamps_preview', { done, n });
    };
    count.addEventListener('change', render);
    document.querySelectorAll('[data-stamp-icon]').forEach((r) => r.addEventListener('change', render));
    render();
}

// « Ma carte de fidélité » : carte à tampons ou à points (affiche les champs du type choisi + exemple chiffré)
const programs = document.querySelectorAll('[data-program]');
if (programs.length) {
    const fmt = (n) => Math.round(n).toLocaleString('fr-FR').replace(/\u202f|\u00a0|\s/g, '\u00a0');
    const sync = () => {
        const p = document.querySelector('[data-program]:checked')?.value || 'stamps';
        document.querySelectorAll('[data-program-box]').forEach((b) => { b.hidden = b.dataset.programBox !== p; });
    };
    const example = () => {
        const out = document.querySelector('[data-pt-example]');
        if (! out) return;
        const step = Number(document.getElementById('point_step').value) || 0;
        const val = Number(document.getElementById('point_value').value) || 0;
        const goal = Number(document.getElementById('points_required').value) || 0;
        out.textContent = step && val && goal
            ? tr('pt_example', { step: fmt(step), val: fmt(val), goal: fmt(goal), amount: fmt(Math.ceil(goal / val) * step) })
            : tr('pt_fill');
    };
    programs.forEach((r) => r.addEventListener('change', sync));
    document.querySelectorAll('[data-pt]').forEach((i) => i.addEventListener('input', example));
    sync(); example();
}

// Paramètres : la langue par défaut est choisie parmi les langues cochées
const defaultLocale = document.querySelector('[data-default-locale]');
if (defaultLocale) {
    const boxes = [...document.querySelectorAll('[data-locale-box]')];
    const sync = () => {
        const on = boxes.filter((b) => b.checked).map((b) => b.value);
        [...defaultLocale.options].forEach((o) => { o.disabled = on.length > 0 && ! on.includes(o.value); });
        if (on.length && ! on.includes(defaultLocale.value)) defaultLocale.value = on[0];
    };
    boxes.forEach((b) => b.addEventListener('change', sync));
    sync();
}

// Textes des rappels : insérer une variable {…} dans le dernier champ utilisé, ou partir du texte proposé
let tokenTarget = null;
document.addEventListener('focusin', (e) => { if (e.target.matches('[data-token-target]')) tokenTarget = e.target; });
document.addEventListener('click', (e) => {
    const tok = e.target.closest('[data-insert-token]');
    if (tok) {
        const t = tokenTarget || document.querySelector('[data-token-target]');
        if (!t) return;
        const [a, b] = [t.selectionStart ?? t.value.length, t.selectionEnd ?? t.value.length];
        const before = t.value.slice(0, a), after = t.value.slice(b);
        const v = (before && !/\s$/.test(before) ? ' ' : '') + (t.dir === 'rtl' && tok.dataset.tokenAr ? tok.dataset.tokenAr : tok.dataset.insertToken) + (after && !/^[\s.,!?:;)،؟]/.test(after) ? ' ' : '');
        if (t.value.length - (b - a) + v.length > t.maxLength) return;
        t.setRangeText(v, a, b, 'end');
        t.focus();
        t.dispatchEvent(new Event('input', { bubbles: true }));
        return;
    }
    const fill = e.target.closest('[data-fill-default]');
    if (fill) {
        const t = document.querySelector(fill.dataset.fillDefault);
        t.value = t.placeholder; // remet le texte proposé
        t.focus();
        t.dispatchEvent(new Event('input', { bubbles: true }));
    }
});

// Installer l'espace commerçant sur le téléphone (Paramètres)
const appInstall = document.querySelector('[data-app-install]');
if (appInstall) {
    const q = (s) => appInstall.querySelector(s);
    const done = () => {
        q('[data-app-btn]').hidden = true;
        q('[data-app-help]').hidden = true;
        q('[data-app-text]').hidden = true;
        q('[data-app-done]').hidden = false;
    };
    if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) done();
    let deferred = null;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
    });
    q('[data-app-btn]').addEventListener('click', async () => {
        // Chrome propose l'installation : sa fenêtre s'ouvre ; sinon (iPhone, autre navigateur) on montre les gestes
        if (!deferred) {
            q('[data-app-help]').hidden = false;
            return;
        }
        // la fenêtre de Chrome ne s'ouvre qu'une fois : un second clic montre les gestes
        const e = deferred;
        deferred = null;
        try {
            await e.prompt();
            if ((await e.userChoice).outcome === 'accepted') done();
        } catch {
            q('[data-app-help]').hidden = false;
        }
    });
    window.addEventListener('appinstalled', done);
    // service worker limité à l'espace commerçant : il ne touche jamais aux cartes des clients
    if ('serviceWorker' in navigator && appInstall.dataset.sw) navigator.serviceWorker.register(appInstall.dataset.sw, { scope: appInstall.dataset.scope }).catch(() => {});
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
