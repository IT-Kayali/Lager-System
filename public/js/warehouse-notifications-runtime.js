(() => {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
                const wrap = document.getElementById('warehouse-notification-wrap');
                const button = document.getElementById('warehouse-notification-button');
                const panel = document.getElementById('warehouse-notification-panel');
                const badge = document.getElementById('warehouse-notification-badge');
                const countLabel = document.getElementById('warehouse-notification-panel-count');
                const list = document.getElementById('warehouse-notification-list');

                if (!wrap || !button || !panel || !badge || !countLabel || !list) {
                    return;
                }

                const endpoint = wrap.dataset.notificationsEndpoint || '';

            if (!endpoint) {
                return;
            }

                // Browser-Hinweise mit Ton (nur bei geöffneter Seite).
                const alerts = window.ErpWarehouseAlerts || null;
                const toggle = document.getElementById('warehouse-alert-toggle');
                const toggleLabel = document.getElementById('warehouse-alert-toggle-label');
                const alertStatus = document.getElementById('warehouse-alert-status');
                const ENABLED_KEY = 'erp-warehouse-alerts';
                const SEEN_KEY = 'erp-warehouse-alerts-seen';
                const workerUrl = wrap.dataset.serviceWorker || '';
                const supportsNotifications = 'Notification' in window;
                let audioContext = null;

                function storageGet(key) {
                    try { return window.localStorage.getItem(key); } catch (error) { return null; }
                }

                function storageSet(key, value) {
                    try { window.localStorage.setItem(key, value); } catch (error) { /* privater Modus */ }
                }

                function alertsEnabled() {
                    return storageGet(ENABLED_KEY) === 'on';
                }

                function readSeen() {
                    try {
                        const parsed = JSON.parse(storageGet(SEEN_KEY) || 'null');
                        return Array.isArray(parsed) ? parsed : null;
                    } catch (error) {
                        return null;
                    }
                }

                // Klingelton direkt im Browser erzeugen (Web Audio, keine Audiodatei nötig).
                function getAudioContext() {
                    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
                    if (!AudioContextClass) {
                        return null;
                    }
                    if (!audioContext) {
                        audioContext = new AudioContextClass();
                    }
                    return audioContext;
                }

                async function resumeAudio() {
                    const context = getAudioContext();
                    if (!context) {
                        return null;
                    }
                    if (context.state !== 'running') {
                        try {
                            await Promise.race([
                                context.resume(),
                                new Promise(function (resolve) { window.setTimeout(resolve, 400); }),
                            ]);
                        } catch (error) {
                            // Browser blockiert Ton bis zur ersten Bedienung der Seite.
                        }
                    }
                    return context.state === 'running' ? context : null;
                }

                function chime(context) {
                    const start = context.currentTime + 0.02;
                    [[880, 0, 0.32], [1318.5, 0.3, 0.6]].forEach(function ([frequency, offset, length]) {
                        const oscillator = context.createOscillator();
                        const gain = context.createGain();
                        oscillator.type = 'sine';
                        oscillator.frequency.value = frequency;
                        gain.gain.setValueAtTime(0.0001, start + offset);
                        gain.gain.exponentialRampToValueAtTime(0.35, start + offset + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.0001, start + offset + length);
                        oscillator.connect(gain);
                        gain.connect(context.destination);
                        oscillator.start(start + offset);
                        oscillator.stop(start + offset + length + 0.05);
                    });
                }

                async function playSound() {
                    const context = await resumeAudio();
                    if (!context) {
                        return false;
                    }
                    chime(context);
                    return true;
                }

                async function serviceWorker() {
                    if (!('serviceWorker' in navigator) || !workerUrl) {
                        return null;
                    }
                    try {
                        await navigator.serviceWorker.register(workerUrl);
                        return await navigator.serviceWorker.ready;
                    } catch (error) {
                        return null;
                    }
                }

                async function showSystemNotification(content, silent) {
                    if (!supportsNotifications || Notification.permission !== 'granted') {
                        return;
                    }
                    const options = { body: content.body, tag: content.tag, silent, data: { url: content.url } };
                    const registration = await serviceWorker();
                    if (registration?.showNotification) {
                        await registration.showNotification(content.title, options);
                        return;
                    }
                    try {
                        const notification = new Notification(content.title, options);
                        notification.onclick = function () {
                            window.focus();
                            if (content.url) {
                                window.location.href = content.url;
                            }
                        };
                    } catch (error) {
                        // Manche Mobilbrowser erlauben Hinweise nur über den Service Worker.
                    }
                }

                function renderAlertToggle() {
                    if (!toggle || !toggleLabel || !alertStatus) {
                        return;
                    }
                    const enabled = alertsEnabled();
                    const permission = supportsNotifications ? Notification.permission : 'unsupported';
                    toggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
                    toggle.classList.toggle('is-active', enabled);
                    toggleLabel.textContent = enabled ? 'Hinweise mit Ton: an' : 'Hinweise mit Ton aktivieren';
                    alertStatus.textContent = !enabled
                        ? ''
                        : permission === 'granted'
                            ? 'Browser-Hinweis und Ton bei neuen Aufträgen und Notizen.'
                            : permission === 'denied'
                                ? 'Browser-Hinweise sind blockiert – nur Ton. In den Website-Einstellungen erlauben.'
                                : permission === 'unsupported'
                                    ? 'Dieser Browser unterstützt keine Hinweise – nur Ton.'
                                    : 'Browser-Hinweise noch nicht erlaubt – nur Ton.';
                }

                async function toggleAlerts() {
                    if (alertsEnabled()) {
                        storageSet(ENABLED_KEY, 'off');
                        renderAlertToggle();
                        return;
                    }
                    storageSet(ENABLED_KEY, 'on');
                    // Ton noch innerhalb des Klicks freigeben, bevor die Berechtigungsabfrage wartet.
                    const unlocked = resumeAudio();
                    if (supportsNotifications && Notification.permission === 'default') {
                        try { await Notification.requestPermission(); } catch (error) { /* abgelehnt */ }
                    }
                    if (supportsNotifications && Notification.permission === 'granted') {
                        serviceWorker();
                    }
                    await unlocked;
                    playSound(); // Testton
                    renderAlertToggle();
                }

                async function announce(items) {
                    if (!alerts) {
                        return;
                    }
                    const result = alerts.detectNew(readSeen(), items);
                    storageSet(SEEN_KEY, JSON.stringify(result.seen));
                    if (result.fresh.length === 0 || !alertsEnabled()) {
                        return;
                    }
                    const played = await playSound();
                    await showSystemNotification(alerts.notificationFor(result.fresh), played);
                }

                toggle?.addEventListener('click', function (event) {
                    event.stopPropagation();
                    toggleAlerts();
                });

                // Ton nach der ersten Bedienung der Seite freigeben (Autoplay-Regeln der Browser).
                ['pointerdown', 'keydown'].forEach(function (name) {
                    document.addEventListener(name, function unlock() {
                        if (alertsEnabled()) {
                            resumeAudio();
                        }
                        document.removeEventListener(name, unlock, true);
                    }, true);
                });

                renderAlertToggle();

                function setOpen(open) {
                    panel.hidden = !open;
                    button.setAttribute('aria-expanded', open ? 'true' : 'false');
                }

                function renderNotifications(payload) {
                    const count = Number(payload?.unread_count || 0);
                    const items = Array.isArray(payload?.items) ? payload.items : [];

                    badge.textContent = count > 99 ? '99+' : String(count);
                    badge.classList.toggle('is-hidden', count < 1);
                    countLabel.textContent = String(count);

                    list.replaceChildren();

                    if (items.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'warehouse-notification-empty';
                        empty.textContent = 'Keine neuen Lageraufträge oder Notizen.';
                        list.appendChild(empty);
                        return;
                    }

                    items.forEach(function (item) {
                        const link = document.createElement('a');
                        link.className = 'warehouse-notification-item';
                        link.href = item.open_url;

                        const icon = document.createElement('span');
                        icon.className = 'warehouse-notification-item-icon';

                        const iconElement = document.createElement('i');
                        iconElement.className = item.type === 'offer'
                            ? 'bi bi-receipt-cutoff'
                            : item.type === 'offer_note'
                                ? 'bi bi-chat-left-text'
                                : 'bi bi-shop';
                        icon.appendChild(iconElement);

                        const copy = document.createElement('span');
                        copy.className = 'warehouse-notification-item-copy';

                        const title = document.createElement('strong');
                        title.textContent = item.title || 'Neue Lager-Benachrichtigung';
                        copy.appendChild(title);

                        if (item.message) {
                            const message = document.createElement('small');
                            message.textContent = item.message;
                            copy.appendChild(message);
                        }

                        if (item.time) {
                            const time = document.createElement('time');
                            time.textContent = item.time;
                            copy.appendChild(time);
                        }

                        link.appendChild(icon);
                        link.appendChild(copy);
                        list.appendChild(link);
                    });
                }

                async function refreshNotifications() {
                    try {
                        const response = await fetch(endpoint, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            credentials: 'same-origin',
                        });

                        if (!response.ok) {
                            return;
                        }

                        const payload = await response.json();
                        renderNotifications(payload);
                        announce(payload?.items);
                    } catch (error) {
                        // Eine kurzzeitig fehlgeschlagene Aktualisierung darf die Oberfläche nicht stören.
                    }
                }

                button.addEventListener('click', function (event) {
                    event.stopPropagation();
                    setOpen(panel.hidden);
                    if (!panel.hidden) {
                        refreshNotifications();
                    }
                });

                document.addEventListener('visibilitychange', function () {
                    if (!document.hidden) {
                        refreshNotifications();
                    }
                });

                panel.addEventListener('click', function (event) {
                    event.stopPropagation();
                });

                document.addEventListener('click', function () {
                    setOpen(false);
                });

                window.setInterval(refreshNotifications, 20000);
                refreshNotifications();
            });
})();
