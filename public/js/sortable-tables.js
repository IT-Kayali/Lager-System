(() => {
    const normalize = (value) => (value || '').replace(/\s+/g, ' ').trim().toLocaleLowerCase('de-DE');
    const path = window.location.pathname.toLocaleLowerCase('de-DE');

    const configurations = [
        {
            matches: ['/products', '/verkauf/produkte'],
            columns: {
                'produktbezeichnung': ['name', 'asc'],
                'code': ['code', 'asc'],
                'produkt': ['name', 'asc'],
                'hersteller': ['manufacturer', 'asc'],
                'code-nummer': ['code', 'asc'],
                'produktcode': ['code', 'asc'],
                'lieferant': ['supplier', 'asc'],
            },
        },
        {
            matches: ['/offers', '/angebote', '/lager/angebote'],
            columns: {
                'angebot': ['number', 'desc'],
                'angebotsnummer': ['number', 'desc'],
                'nummer': ['number', 'desc'],
                'datum': ['date', 'desc'],
                'erstellt': ['date', 'desc'],
                'status': ['status', 'asc'],
                'gesamt': ['total', 'desc'],
                'gesamtbetrag': ['total', 'desc'],
            },
        },
        {
            matches: ['/branch-withdrawals', '/filialausgaenge', '/verkauf/filialausgaenge'],
            columns: {
                'auftrag': ['number', 'desc'],
                'filialausgang': ['number', 'desc'],
                'nummer': ['number', 'desc'],
                'datum': ['date', 'desc'],
                'filiale': ['branch', 'asc'],
                'status': ['status', 'asc'],
            },
        },
        {
            matches: ['/batches', '/chargen'],
            columns: {
                'charge': ['batch', 'asc'],
                'chargennummer': ['batch', 'asc'],
                'batchnummer': ['batch', 'asc'],
                'produkt': ['product', 'asc'],
                'wareneingang': ['received', 'asc'],
                'lieferdatum': ['received', 'asc'],
                'ablaufdatum': ['expires', 'asc'],
                'ablauf': ['expires', 'asc'],
                'menge': ['quantity', 'asc'],
            },
        },
        {
            matches: ['/customers', '/kunden', '/crm/kunden'],
            columns: {
                'kunde': ['name', 'asc'],
                'nummer': ['number', 'asc'],
                'name': ['name', 'asc'],
                'firma': ['name', 'asc'],
                'kundennummer': ['number', 'asc'],
                'gruppe': ['group', 'asc'],
                'kundengruppe': ['group', 'asc'],
                'ort': ['city', 'asc'],
                'stadt': ['city', 'asc'],
            },
        },
        {
            matches: ['/product-categories', '/kategorien'],
            columns: {
                'kategorie': ['name', 'asc'],
                'name': ['name', 'asc'],
                'priorität': ['priority', 'asc'],
            },
        },
        {
            matches: ['/suppliers', '/lieferanten'],
            columns: {
                'lieferant': ['name', 'asc'],
                'firma': ['name', 'asc'],
                'lieferantennummer': ['number', 'asc'],
                'nummer': ['number', 'asc'],
                'ansprechpartner': ['contact', 'asc'],
                'ort': ['city', 'asc'],
                'stadt': ['city', 'asc'],
            },
        },
    ];

    const config = configurations.find((entry) => entry.matches.some((match) => path === match || path.startsWith(`${match}/`)));

    if (!config) {
        return;
    }

    function enhance() {
        const currentUrl = new URL(window.location.href);
        const currentSort = currentUrl.searchParams.get('sort') || '';
        const currentDirection = currentUrl.searchParams.get('direction') || '';

        document.querySelectorAll('table.list thead th').forEach((th) => {
            if (th.querySelector('[data-table-sort-link]')) {
                return;
            }

            const definition = config.columns[normalize(th.textContent)];

            if (!definition) {
                return;
            }

            const [sortKey, defaultDirection] = definition;
            const active = currentSort === sortKey;
            const nextDirection = active
                ? (currentDirection === 'asc' ? 'desc' : 'asc')
                : defaultDirection;

            const target = new URL(window.location.href);
            target.searchParams.set('sort', sortKey);
            target.searchParams.set('direction', nextDirection);
            target.searchParams.delete('page');

            const link = document.createElement('a');
            link.href = target.toString();
            link.dataset.tableSortLink = '1';
            link.dataset.liveLink = '';
            link.className = 'so';
            link.setAttribute('aria-label', `${th.textContent.trim()} sortieren`);

            const text = document.createElement('span');
            text.textContent = th.textContent.trim();

            const arrow = document.createElement('i');
            arrow.className = 'bi bi-chevron-down';
            arrow.setAttribute('aria-hidden', 'true');

            if (active) {
                th.setAttribute('aria-sort', currentDirection === 'asc' ? 'ascending' : 'descending');
            }

            link.append(text, arrow);
            th.replaceChildren(link);
        });
    }

    enhance();
    // Nach einer Suche ohne Neuladen ist die Tabelle neu.
    document.addEventListener('erp:list', enhance);
})();
