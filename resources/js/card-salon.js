// Bloc « Salon » de la carte (commerce lié à 01Salon) : une seule carte pour la fidélité, le tour et les rendez-vous.
// L'état vient de 01Salon via la carte (JSON) ; mis à jour toutes les 20 s tant qu'un tour est en cours.
const root = document.querySelector('[data-salon]');
if (root) initSalon(root);

function initSalon(root) {
    const base = root.dataset.salon;
    const csrf = root.dataset.csrf;
    const intl = root.dataset.intl;
    const T = JSON.parse(root.dataset.text);
    const body = root.querySelector('[data-salon-body]');
    const statusEl = root.querySelector('[data-salon-status]');

    let state = null;
    let flash = null; // { ok | err: texte }
    let busy = false;
    let timer = null;
    const book = { open: false, service: null, staff: '', date: null, time: null, slots: null, loading: false };

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const t = (key, rep = {}) => Object.entries(rep).reduce((s, [k, v]) => s.split(':' + k).join(v), T[key] ?? key);

    async function api(method, path = '', data = null) {
        const get = method === 'GET';
        const url = base + path + (get && data ? '?' + new URLSearchParams(data) : '');
        const res = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(get ? {} : { 'Content-Type': 'application/json' }) },
            body: get ? undefined : JSON.stringify(data ?? {}),
        });
        let json = {};
        try { json = await res.json(); } catch { /* réponse vide */ }
        if (!res.ok) throw new Error(json.message || T.error);
        return json;
    }

    async function load() {
        try {
            set(await api('GET'));
        } catch (e) {
            flash = { err: e.message };
            render();
            schedule(60000);
        }
    }

    function set(next) {
        state = next;
        render();
        schedule(state && state.ticket ? 20000 : 0);
    }

    function schedule(ms) {
        clearTimeout(timer);
        if (ms) timer = setTimeout(load, ms);
    }

    document.addEventListener('visibilitychange', () => { if (!document.hidden && state) load(); });

    // ---------- dates ----------
    const noon = (date) => new Date(date + 'T12:00:00');
    function dayDiff(date) {
        const today = new Date();
        today.setHours(12, 0, 0, 0);
        return Math.round((noon(date) - today) / 86400000);
    }
    function dayLabel(date) {
        const diff = dayDiff(date);
        if (diff === 0) return T.today;
        if (diff === 1) return T.tomorrow;
        return new Intl.DateTimeFormat(intl, { weekday: 'long', day: 'numeric', month: 'long' }).format(noon(date));
    }
    function dayChip(date) {
        const d = noon(date);
        const diff = dayDiff(date);
        const top = diff === 0 ? T.today : diff === 1 ? T.tomorrow : new Intl.DateTimeFormat(intl, { weekday: 'short' }).format(d);
        return `<small>${esc(top)}</small><b dir="ltr">${d.getDate()}</b><small>${esc(new Intl.DateTimeFormat(intl, { month: 'short' }).format(d))}</small>`;
    }

    // ---------- affichage ----------
    function render() {
        if (state && !state.need_phone && statusEl) {
            statusEl.hidden = false;
            statusEl.className = 'salon-status ' + (state.open_now ? 'on' : 'off');
            statusEl.textContent = state.open_now ? T.open : T.closed_now;
        }
        let html = flash ? `<p class="flash ${flash.ok ? 'ok' : 'err'}">${esc(flash.ok || flash.err)}</p>` : '';

        if (!state) {
            body.innerHTML = html || `<p class="hint">…</p>`;
            return;
        }
        if (state.need_phone) {
            body.innerHTML = html + `<form class="salon-phone" data-s-phone>
                <p>${esc(T.need_phone)}</p>
                <input name="phone" type="tel" inputmode="tel" maxlength="20" autocomplete="tel" dir="ltr" required placeholder="0555 12 34 56" aria-label="${esc(T.your_phone)}">
                <button class="btn">${esc(T.save_phone)}</button>
            </form>`;
            return;
        }

        const hours = (state.hours_today || []).join(' · ');
        if (state.ticket) {
            html += ticketHtml(state.ticket);
        } else if (state.queue) {
            if (state.queue.accepts) {
                html += `<p class="salon-line">${esc(t('waiting', { n: state.queue.waiting, m: state.queue.eta }))}</p>
                    <button class="btn big" data-s-take ${busy ? 'disabled' : ''}>💈 ${esc(T.take)}</button>`;
            } else {
                html += `<p class="salon-line muted">${esc(T.queue_closed)}${hours ? '<br>' + esc(t('hours_today', { h: hours })) : ''}</p>`;
            }
        } else if (hours) {
            html += `<p class="salon-line muted">${esc(t('hours_today', { h: hours }))}</p>`;
        }

        if (state.bookings && state.bookings.length) {
            html += `<div class="salon-bookings"><p class="s-label">${esc(T.my_bookings)}</p>` + state.bookings.map((b) => `
                <div class="s-booking">
                    <div><b>${esc(dayLabel(b.date))} · <span dir="ltr">${esc(b.time)}</span></b>
                    <small>${esc(b.service)}${b.staff ? ' · ' + esc(t('called_by', { name: b.staff })) : ''}</small></div>
                    ${b.cancellable ? `<button class="s-link" data-s-cancel-booking="${b.id}" ${busy ? 'disabled' : ''}>${esc(T.cancel)}</button>` : ''}
                </div>`).join('') + `</div>`;
        }

        if (state.booking) {
            html += book.open ? bookingHtml(state.booking) : `<button class="btn ${state.ticket || (state.queue && state.queue.accepts) ? 'ghost' : 'big'}" data-s-open-book>📅 ${esc(T.book)}</button>`;
        }

        body.innerHTML = html;
    }

    function ticketHtml(ticket) {
        const called = ticket.status === 'called';
        const line = called
            ? T.called + (ticket.staff ? ' (' + t('called_by', { name: ticket.staff }) + ')' : '')
            : ticket.ahead === 0 ? T.next : t('ahead', { n: ticket.ahead, m: ticket.eta });
        return `<div class="s-ticket ${called ? 'called' : ''}">
                <small>${esc(T.ticket)}</small>
                <b dir="ltr">${esc(ticket.number)}</b>
                <p>${esc(line)}</p>
                <button class="s-link" data-s-cancel-ticket ${busy ? 'disabled' : ''}>${esc(T.cancel_ticket)}</button>
            </div>
            ${called ? '' : `<p class="hint center">${esc(T.notify_hint)}</p>`}`;
    }

    function bookingHtml(b) {
        if (!book.service && b.services.length === 1) book.service = b.services[0].id;
        if (!book.date) book.date = (b.days.find((d) => d.open) || {}).date || null;

        let html = `<div class="s-book">
            <p class="s-label">${esc(T.service)}</p>
            <div class="s-services">` + b.services.map((s) => `
                <button type="button" class="s-service ${book.service === s.id ? 'on' : ''}" data-s-service="${s.id}">
                    <span>${esc(s.name)}<small dir="ltr">${esc(s.duration)} min</small></span>${s.price ? `<b dir="ltr">${esc(s.price)} DA</b>` : ''}
                </button>`).join('') + `</div>`;

        if (b.staff.length > 1) {
            html += `<p class="s-label">${esc(T.barber)}</p><div class="s-chips">
                <button type="button" class="s-chip ${book.staff === '' ? 'on' : ''}" data-s-staff="">${esc(T.any)}</button>` +
                b.staff.map((m) => `<button type="button" class="s-chip ${String(book.staff) === String(m.id) ? 'on' : ''}" data-s-staff="${m.id}">${esc(m.name)}</button>`).join('') + `</div>`;
        }

        html += `<p class="s-label">${esc(T.day)}</p><div class="s-days">` +
            b.days.map((d) => `<button type="button" class="s-day ${book.date === d.date ? 'on' : ''}" data-s-date="${d.date}" ${d.open ? '' : 'disabled'}>${dayChip(d.date)}</button>`).join('') + `</div>`;

        if (!book.service) {
            html += `<p class="hint">${esc(T.pick_service)}</p>`;
        } else if (book.loading || book.slots === null) {
            html += `<p class="hint">…</p>`;
        } else if (!book.slots.length) {
            html += `<p class="hint">${esc(T.no_slot)}</p>`;
        } else {
            html += `<div class="s-slots" dir="ltr">` + book.slots.map((s) => `<button type="button" class="s-slot ${book.time === s ? 'on' : ''}" data-s-time="${s}">${s}</button>`).join('') + `</div>`;
        }

        html += `<button class="btn" data-s-book ${book.time && !busy ? '' : 'disabled'}>${esc(T.confirm)}</button>
            <button type="button" class="s-link center" data-s-close-book>${esc(T.cancel)}</button></div>`;
        return html;
    }

    async function loadSlots() {
        book.time = null;
        if (!book.service || !book.date) { book.slots = null; render(); return; }
        book.loading = true;
        render();
        try {
            const res = await api('GET', '/creneaux', { service: book.service, date: book.date, ...(book.staff ? { staff: book.staff } : {}) });
            book.slots = res.slots || [];
        } catch (e) {
            book.slots = [];
            flash = { err: e.message };
        }
        book.loading = false;
        render();
    }

    async function act(fn, okText = null) {
        if (busy) return;
        busy = true;
        flash = null;
        render();
        try {
            const next = await fn();
            busy = false;
            flash = okText ? { ok: okText } : null;
            set(next);
        } catch (e) {
            busy = false;
            flash = { err: e.message };
            render();
        }
    }

    // ---------- gestes ----------
    root.addEventListener('click', (e) => {
        const el = e.target.closest('button');
        if (!el || !root.contains(el) || el.disabled) return;
        const d = el.dataset;

        if ('sTake' in d) act(() => api('POST', '/tour'));
        else if ('sCancelTicket' in d) { if (confirm(T.cancel_ticket_q)) act(() => api('POST', '/tour/annuler')); }
        else if ('sCancelBooking' in d) { if (confirm(T.cancel_booking_q)) act(() => api('POST', `/rdv/${d.sCancelBooking}/annuler`)); }
        else if ('sOpenBook' in d) { book.open = true; flash = null; render(); if (book.service) loadSlots(); else if (state.booking.services.length === 1) { book.service = state.booking.services[0].id; loadSlots(); } }
        else if ('sCloseBook' in d) { book.open = false; render(); }
        else if ('sService' in d) { book.service = Number(d.sService); loadSlots(); }
        else if ('sStaff' in d) { book.staff = d.sStaff; loadSlots(); }
        else if ('sDate' in d) { book.date = d.sDate; loadSlots(); }
        else if ('sTime' in d) { book.time = d.sTime; render(); }
        else if ('sBook' in d) {
            act(async () => {
                const res = await api('POST', '/rdv', { service: book.service, date: book.date, time: book.time, ...(book.staff ? { staff: Number(book.staff) } : {}) });
                Object.assign(book, { open: false, time: null, slots: null });
                return res;
            }, T.booked);
        }
    });

    root.addEventListener('submit', (e) => {
        const form = e.target.closest('[data-s-phone]');
        if (!form) return;
        e.preventDefault();
        act(() => api('POST', '/telephone', { phone: form.phone.value }));
    });

    load();
}
