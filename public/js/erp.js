/* Alowidat ERP: gemeinsames Verhalten aller Seiten.
   Menüs, Rückfragen, Hell/Dunkel, Suche ohne Neuladen, Warnung bei ungespeicherten Eingaben. */
(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const csrf = () => $('meta[name="csrf-token"]')?.content || '';

    /* ---------- Fenster ---------- */
    function dialogElement(className) {
        const dialog = document.createElement('dialog');
        dialog.className = className;
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        return dialog;
    }

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    /** Rückfrage im Design der Anwendung. Liefert true bei Zustimmung. */
    function ask({ title, text = '', ok = 'OK', cancel = 'Abbrechen', danger = false }) {
        return new Promise((resolve) => {
            const dialog = dialogElement('frage');
            const actions = element('div', 'a');
            const no = element('button', 'btn', cancel);
            const yes = element('button', `btn ${danger ? 'del' : 'pri'}`, ok);
            let answer = false;

            no.type = yes.type = 'button';
            no.addEventListener('click', () => dialog.close());
            yes.addEventListener('click', () => { answer = true; dialog.close(); });
            actions.append(no, yes);
            dialog.setAttribute('role', 'alertdialog');
            dialog.append(element('h2', '', title));
            if (text) dialog.append(element('p', 'pw', text));
            dialog.append(actions);
            dialog.addEventListener('close', () => resolve(answer));
            dialog.showModal();
            (danger ? no : yes).focus();
        });
    }
    window.erpAsk = ask;

    /* Text aus data-confirm: „Frage?|Erklärung|Knopf“, der Rest ist freiwillig. */
    window.erpConfirm = (message) => {
        const [title, text = '', ok = ''] = String(message || 'Aktion wirklich ausführen?').split('|');
        const danger = /lösch|storn|zurücksetz|entfern|ersetz|0 €/i.test(title);
        const word = ok || (/lösch/i.test(title) ? 'Löschen' : /storn/i.test(title) ? 'Stornieren' : /entfern/i.test(title) ? 'Entfernen' : 'Ja');
        return ask({ title, text, ok: word, danger });
    };

    /* Vorschau für Einträge ohne eigene Seite: data-pv='{"t":"Titel","r":[["Feld","Wert"]]}' */
    function preview(source) {
        let data;
        try { data = JSON.parse(source.dataset.pv); } catch (error) { return; }
        const dialog = dialogElement('pv');
        const actions = element('div', 'a');
        const close = element('button', 'btn', 'Schließen');
        close.type = 'button';
        close.addEventListener('click', () => dialog.close());
        dialog.append(element('h2', '', data.t));
        (data.r || []).forEach(([label, value]) => {
            const row = element('div', 'row');
            row.append(element('span', 'g v', label), element('span', 'right pw', value || '—'));
            dialog.append(row);
        });
        if (data.u) {
            const link = element('a', 'btn pri', data.ul || 'Öffnen');
            link.href = data.u;
            actions.append(link);
        }
        actions.prepend(close);
        dialog.append(actions);
        dialog.showModal();
    }

    document.addEventListener('click', (event) => {
        if (event.target instanceof HTMLDialogElement) event.target.close();
    });

    /* ---------- Drei-Punkte-Menüs ---------- */
    let openMenu = null;

    function closeMenu(focus = false) {
        if (!openMenu) return;
        const { button, menu } = openMenu;
        menu.classList.remove('open');
        button.setAttribute('aria-expanded', 'false');
        openMenu = null;
        if (focus) button.focus();
    }

    function showMenu(button) {
        const menu = button.parentElement.querySelector('.menu');
        if (!menu) return;
        closeMenu();
        menu.classList.add('open');
        const rect = button.getBoundingClientRect();
        const width = menu.offsetWidth;
        const height = menu.offsetHeight;
        const left = Math.max(8, Math.min(innerWidth - width - 8, rect.right - width));
        const below = rect.bottom + 6;
        const top = below + height + 8 > innerHeight ? Math.max(8, rect.top - height - 6) : below;
        menu.style.left = `${Math.round(left)}px`;
        menu.style.top = `${Math.round(top)}px`;
        button.setAttribute('aria-expanded', 'true');
        openMenu = { button, menu };
        menu.querySelector('a,button:not([disabled])')?.focus({ preventScroll: true });
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-menu]');
        if (button) {
            event.preventDefault();
            if (openMenu?.button === button) closeMenu(true); else showMenu(button);
            return;
        }
        if (openMenu && (!openMenu.menu.contains(event.target) || event.target.closest('a,button'))) closeMenu();
    });
    window.addEventListener('scroll', (event) => { if (openMenu && !openMenu.menu.contains(event.target)) closeMenu(); }, true);
    window.addEventListener('resize', () => closeMenu());
    document.addEventListener('keydown', (event) => {
        if (openMenu) {
            const items = $$('a,button:not([disabled])', openMenu.menu).filter((item) => item.offsetParent);
            const index = items.indexOf(document.activeElement);
            if (event.key === 'Escape') { event.preventDefault(); closeMenu(true); }
            if (event.key === 'ArrowDown') { event.preventDefault(); items[(index + 1) % items.length]?.focus(); }
            if (event.key === 'ArrowUp') { event.preventDefault(); items[(index - 1 + items.length) % items.length]?.focus(); }
            if (event.key === 'Tab') closeMenu();
        }
        if ((event.key === 'Enter' || event.key === ' ') && event.target.matches?.('[data-pv]')) {
            event.preventDefault();
            preview(event.target);
        }
    });

    document.addEventListener('click', (event) => {
        const source = event.target.closest?.('[data-pv]');
        if (source && !event.target.closest('a,button,form,input,select,label')) preview(source);
    });

    /* ---------- Hell und Dunkel ---------- */
    document.addEventListener('click', async (event) => {
        const button = event.target.closest?.('[data-theme-set]');
        if (!button) return;
        event.preventDefault();
        const theme = button.dataset.themeSet === 'light' ? 'light' : 'dark';
        document.documentElement.dataset.theme = theme;
        const dark = theme === 'dark';
        $$('[data-theme-set]').forEach((item) => {
            if (item.closest('.seg')) {
                item.setAttribute('aria-pressed', String(item.dataset.themeSet === theme));
                return;
            }
            const label = `${dark ? 'Helles' : 'Dunkles'} Design`;
            item.dataset.themeSet = dark ? 'light' : 'dark';
            item.title = label;
            item.setAttribute('aria-label', `${label} einschalten`);
            const icon = $('.bi', item);
            if (icon) icon.className = `bi bi-${dark ? 'sun' : 'moon'}`;
        });
        document.dispatchEvent(new CustomEvent('erp:theme', { detail: theme }));
        try {
            const response = await fetch('/konto/darstellung', {
                method: 'PUT',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ theme }),
            });
            if (!response.ok) throw new Error(String(response.status));
        } catch (error) {
            window.premiumToast?.('error', 'Design nicht gespeichert', 'Bitte Seite neu laden und noch einmal versuchen.');
        }
    });

    /* ---------- Glocke: auf dem Handy oben, sonst in der Seitenleiste ---------- */
    const phone = window.matchMedia('(max-width: 860px)');
    function placeBell() {
        const bell = $('#warehouse-notification-wrap');
        const slot = $(`[data-bell-slot="${phone.matches ? 'top' : 'side'}"]`);
        if (bell && slot && bell.parentElement !== slot) slot.append(bell);
    }
    phone.addEventListener('change', placeBell);

    /* ---------- Filterleisten ---------- */
    /* Passt eine Leiste nicht in die Breite, wird sie zum Auswahlfeld: nichts ist abgeschnitten. */
    function fitSegments() {
        $$('.main .seg').forEach((bar) => {
            let select = bar.nextElementSibling;
            const items = $$('a,button', bar);
            if (!items.length) return;
            if (!select?.classList.contains('segsel')) {
                const active = items.find((item) => item.matches('[aria-current],[aria-pressed="true"]')) || items[0];
                select = element('select', `in segsel no-tomselect ${active.className}`);
                select.setAttribute('aria-label', bar.getAttribute('aria-label') === 'Filter' ? 'Status filtern' : bar.getAttribute('aria-label') || 'Auswahl');
                items.forEach((item) => {
                    const count = $('i', item)?.textContent.trim();
                    const label = Array.from(item.childNodes).filter((node) => node.nodeName !== 'I').map((node) => node.textContent).join('').trim();
                    const option = element('option', '', count ? `${label} (${count})` : label);
                    option.selected = item === active;
                    select.append(option);
                });
                select.addEventListener('change', () => items[select.selectedIndex].click());
                bar.after(select);
            }
            bar.hidden = false;
            select.hidden = true;
            const tight = bar.scrollWidth > bar.clientWidth + 1;
            bar.hidden = tight;
            select.hidden = !tight;
        });
    }

    /* Hinweis im Suchfeld nur zeigen, wenn er ganz hineinpasst, sonst kurz „Suchen“. */
    const measure = document.createElement('canvas').getContext('2d');
    function fitPlaceholders() {
        $$('.srch input').forEach((input) => {
            input.dataset.hint ??= input.placeholder;
            const style = getComputedStyle(input);
            measure.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
            const room = input.getBoundingClientRect().width - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight) - 4;
            input.placeholder = measure.measureText(input.dataset.hint).width > room ? 'Suchen' : input.dataset.hint;
        });
    }
    const fit = () => { fitSegments(); fitPlaceholders(); };
    window.addEventListener('resize', fit);

    /* ---------- Listen: suchen und filtern ohne Neuladen ---------- */
    let liveRequest = null;
    let liveTimer = null;

    async function loadList(url, { push = false } = {}) {
        liveRequest?.abort();
        liveRequest = new AbortController();
        const region = $('[data-live]');
        region?.classList.add('lade');
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                signal: liveRequest.signal,
                headers: { Accept: 'text/html', 'X-Erp-Liste': '1' },
            });
            const html = await response.text();
            const next = new DOMParser().parseFromString(html, 'text/html');
            const fresh = $$('[data-live]', next);
            const current = $$('[data-live]');
            if (!response.ok || !fresh.length || fresh.length !== current.length) {
                window.location.href = url;
                return;
            }
            current.forEach((node, index) => node.replaceWith(document.adoptNode(fresh[index])));
            const target = response.redirected ? response.url : url;
            if (push) history.pushState({ erpList: true }, '', target); else history.replaceState({ erpList: true }, '', target);
            fit();
            document.dispatchEvent(new CustomEvent('erp:list'));
        } catch (error) {
            if (error.name !== 'AbortError') window.location.href = url;
        }
    }

    function formUrl(form) {
        const url = new URL(form.action, location.href);
        const params = new URLSearchParams();
        // Zwei Listen auf einer Seite (Benutzer und Protokoll) behalten gegenseitig ihre Filter.
        $$('form[data-live-form]').forEach((item) => new FormData(item).forEach((value, key) => { if (value !== '') params.append(key, value); }));
        const current = new URL(location.href).searchParams;
        ['sort', 'direction'].forEach((key) => { if (current.get(key) && !params.has(key)) params.set(key, current.get(key)); });
        if (![...params.keys()].length) params.set('reset', '1');
        url.search = params.toString();
        return url.toString();
    }

    function initList() {
        $$('form[data-live-form]').forEach(bindList);
    }

    function bindList(form) {
        if (form.dataset.bound === '1') return;
        form.dataset.bound = '1';
        const start = (delay) => {
            clearTimeout(liveTimer);
            liveTimer = setTimeout(() => {
                form.classList.toggle('aktiv', true);
                loadList(formUrl(form));
            }, delay);
        };
        form.addEventListener('submit', (event) => { event.preventDefault(); start(0); });
        form.addEventListener('input', (event) => { if (event.target.matches('input[type="search"]')) start(320); });
        form.addEventListener('change', (event) => { if (!event.target.matches('input[type="search"]')) start(0); });
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[data-live-link]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button) return;
        event.preventDefault();
        const url = new URL(link.href);
        const forms = $$('form[data-live-form]');
        if (link.hasAttribute('data-live-reset')) {
            forms.forEach((form) => {
                $$('input[type="search"]', form).forEach((input) => { input.value = ''; });
                $$('input[type="checkbox"]', form).forEach((input) => { input.checked = false; });
                $$('select', form).forEach((select) => { select.selectedIndex = 0; select.classList.remove('an'); });
            });
        }
        // Status und Seite stehen in versteckten Feldern, damit die nächste Suche sie behält.
        $$('input[type="hidden"][data-seg-field]').forEach((input) => { input.value = url.searchParams.get(input.name) || ''; });
        loadList(url.toString());
        if (link.hasAttribute('data-live-top')) window.scrollTo({ top: 0 });
    });

    document.addEventListener('change', (event) => {
        if (event.target.matches?.('select.fil')) event.target.classList.toggle('an', event.target.value !== '');
    });

    /* ---------- Ungespeicherte Eingaben ---------- */
    let dirty = false;
    let leaving = false;
    const trackable = (target) => {
        const form = target.form || target.closest?.('form');
        return Boolean(form?.hasAttribute('data-dirty')) && !target.matches('[type="search"],.segsel,[data-no-dirty]');
    };
    window.erpDirty = (value = true) => { dirty = value; };
    ['input', 'change'].forEach((name) => document.addEventListener(name, (event) => {
        if (event.isTrusted && trackable(event.target)) dirty = true;
        else if (event.target.tomselect && trackable(event.target) && event.target.closest('form')?.matches(':focus-within')) dirty = true;
    }));
    // Am Fenster, also nach allen Rückfragen: nur wirklich gesendete Formulare zählen.
    window.addEventListener('submit', (event) => { if (!event.defaultPrevented) leaving = true; });
    window.addEventListener('beforeunload', (event) => { if (dirty && !leaving) event.preventDefault(); });
    window.addEventListener('pageshow', () => { leaving = false; });
    document.addEventListener('click', async (event) => {
        const link = event.target.closest?.('a[href]');
        if (!dirty || !link || link.target === '_blank' || link.hasAttribute('download') || event.ctrlKey || event.metaKey) return;
        const url = new URL(link.href, location.href);
        if (!/^https?:$/.test(url.protocol) || (url.pathname === location.pathname && url.hash)) return;
        event.preventDefault();
        event.stopPropagation();
        const go = await ask({
            title: 'Eingaben nicht gespeichert',
            text: 'Wenn du die Seite verlässt, gehen deine Änderungen verloren.',
            ok: 'Verwerfen',
            cancel: 'Weiter bearbeiten',
            danger: true,
        });
        if (go) { leaving = true; location.href = link.href; }
    }, true);

    /* ---------- Formulare ---------- */
    document.addEventListener('change', (event) => {
        const input = event.target;
        if (input.type === 'file') {
            const text = input.closest('.drop')?.querySelector('small');
            if (text) text.textContent = input.files[0]?.name || 'Noch keine Datei';
        }
        if (input.dataset?.show) {
            const box = document.getElementById(input.dataset.show);
            if (box) box.hidden = !input.checked;
        }
    });
    document.addEventListener('input', (event) => {
        const input = event.target;
        if (input.type === 'color') {
            const text = input.parentElement.querySelector('.num');
            if (text) text.textContent = input.value;
        }
        if (input.dataset?.rowFilter !== undefined) {
            const panel = input.closest('.panel');
            const query = input.value.trim().toLocaleLowerCase('de-DE');
            let hits = 0;
            $$('[data-filter-row]', panel).forEach((row) => {
                row.hidden = !row.textContent.toLocaleLowerCase('de-DE').includes(query);
                hits += row.hidden ? 0 : 1;
            });
            const empty = $('[data-filter-empty]', panel);
            if (empty) empty.hidden = hits > 0;
        }
    });

    /* Kundengruppe bearbeiten: Farbe sofort in der Vorschau zeigen (gleiche Rechnung wie CustomerGroup::hueSaturation) */
    const paintGroup = (form) => {
        const color = $('[data-background-color]', form)?.value;
        const badge = $('[data-group-preview]', form.closest('details') || form);
        if (!color || !badge) return;
        const [r, g, b] = [1, 3, 5].map((i) => parseInt(color.slice(i, i + 2), 16) / 255);
        const max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min;
        const l = (max + min) / 2;
        const h = !d ? 0 : max === r ? ((g - b) / d + 6) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
        const s = !d ? 0 : d / (1 - Math.abs(2 * l - 1));
        badge.style.setProperty('--gh', Math.round(h * 60));
        badge.style.setProperty('--gs', Math.min(72, Math.round(s * 100)) + '%');
    };
    document.addEventListener('input', (event) => {
        /* Knopffarben: nur die Vorschau färben, gespeichert wird erst mit dem Knopf */
        const role = { primary_button_background: ['primary', 'backgroundColor'], primary_button_text: ['primary', 'color'], secondary_button_background: ['secondary', 'backgroundColor'], secondary_button_text: ['secondary', 'color'] }[event.target.id];
        if (role) document.getElementById(`${role[0]}-button-preview`)?.style.setProperty(role[1] === 'color' ? 'color' : 'background-color', event.target.value);
        const form = event.target.closest?.('[data-customer-group-editor]');
        if (!form) return;
        if (event.target.type === 'color') paintGroup(form);
        const badge = $('[data-group-preview]', form.closest('details') || form);
        if (badge && event.target.matches('[data-group-name]')) badge.textContent = event.target.value.trim() || 'Neue Gruppe';
    });

    /* Rückmeldung aus Livewire-Seiten */
    window.addEventListener('erp-toast', (event) => window.premiumToast?.(event.detail.type, event.detail.title, event.detail.text));

    /* Einstellungen: nach einem Eingabefehler die richtige Unterseite öffnen, sonst oben beginnen */
    function initSubpages() {
        const pages = $$('.unter');
        if (!pages.length) return;
        const failed = location.hash ? null : pages.find((page) => $('.er, .note[role=alert], [data-mit-fehler]', page) && !$('[data-speicherfehler]', page));
        if (failed) location.hash = failed.id;
        const top = () => { if (pages.some((page) => '#' + page.id === location.hash) || location.hash === '#uebersicht') window.scrollTo(0, 0); fit(); };
        window.addEventListener('hashchange', top);
        top();
        $$('[data-customer-group-editor]').forEach(paintGroup);
    }

    function init() {
        initSubpages();
        placeBell();
        initList();
        fit();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
    window.addEventListener('load', fit);
})();
