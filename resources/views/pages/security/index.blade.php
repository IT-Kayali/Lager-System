<x-layouts.premium title="Rechte & Sicherheit" subtitle="Benutzerverwaltung, Rollen und Aktivitätsprotokoll.">
    @if (session('success'))
        <div class="premium-alert">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="premium-alert" data-csp-style="s-0b92fcc8">
            {{ session('error') }}
        </div>
    @endif

    <section class="premium-card" data-csp-style="s-5a64b1be">
        <div class="premium-toolbar">
            <div>
                <h2 data-csp-style="s-0a51f0a6">Benutzer & Rollen</h2>
                <p class="premium-muted" data-csp-style="s-3ca59c3a">
                    Admin hat Vollzugriff. Manager, Lager und Verkauf sehen nur die für ihre Rolle freigegebenen Bereiche.
                </p>
            </div>

            <a href="{{ route('security.users.create') }}" class="premium-btn gold">
                <i class="bi bi-person-plus"></i>
                Benutzer erstellen
            </a>
        </div>

        <div class="premium-table-wrap">
            <table class="premium-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Benutzername</th>
                        <th>E-Mail</th>
                        <th>Rolle</th>
                        <th>Status</th>
                        <th>Erstellt</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td><strong>{{ $user->name }}</strong></td>
                            <td><strong>{{ $user->username ?? '–' }}</strong></td>
                            <td>{{ $user->email ?: '–' }}</td>
                            <td><span class="premium-badge ok">{{ $user->roleLabel() }}</span></td>
                            <td>
                                @if ($user->is_active)
                                    <span class="premium-badge ok">Aktiv</span>
                                @else
                                    <span class="premium-badge critical">Inaktiv</span>
                                @endif
                            </td>
                            <td>{{ $user->created_at?->format('d.m.Y') }}</td>
                            <td>
                                <div class="premium-actions">
                                    <a class="premium-icon-btn" href="{{ route('security.users.edit', $user) }}" title="Bearbeiten">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    @if ($user->id !== auth()->id())
                                        <form method="POST" action="{{ route('security.users.destroy', $user) }}" data-confirm="Benutzer wirklich löschen?">
                                            @csrf
                                            @method('DELETE')
                                            <button class="premium-icon-btn premium-danger" type="submit" title="Löschen">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="premium-card">
        <div class="premium-toolbar">
            <div>
                <h2 data-csp-style="s-0a51f0a6">Aktivitätsprotokoll</h2>
                <p class="premium-muted" data-csp-style="s-3ca59c3a">
                    Benutzeraktionen, Preisänderungen, PDF-Erzeugungen, Angebote und Lagerereignisse.
                </p>
            </div>
        </div>

        <form method="GET" action="{{ route('security.index') }}" class="premium-search" data-csp-style="s-d9fcbe51">
            <input
                name="action"
                value="{{ $filters['action'] }}"
                class="premium-input"
                data-csp-style="s-196e5ceb"
                placeholder="Aktion suchen, z. B. offer"
            >

            <select name="entity" class="premium-select" data-csp-style="s-fd551037">
                <option value="">Alle Entities</option>
                @foreach ($entities as $entity)
                    <option value="{{ $entity }}" @selected($filters['entity'] === $entity)>
                        {{ $entity }}
                    </option>
                @endforeach
            </select>

            <select name="user_id" class="premium-select" data-csp-style="s-fd551037">
                <option value="">Alle Benutzer</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected((string) $filters['user_id'] === (string) $user->id)>
                        {{ $user->name }}
                    </option>
                @endforeach
            </select>

            <button class="premium-btn" type="submit">
                <i class="bi bi-search"></i>
                Filtern
            </button>

            @if ($filters['action'] || $filters['entity'] || $filters['user_id'])
                <a href="{{ route('security.index', ['reset' => 1]) }}" class="premium-btn">
                    <i class="bi bi-x-lg"></i>
                    Zurücksetzen
                </a>
            @endif
        </form>

        <div class="premium-table-wrap">
            <table class="premium-table">
                <thead>
                    <tr>
                        <th>Zeit</th>
                        <th>Benutzer</th>
                        <th>Aktion</th>
                        <th>Entity</th>
                        <th>IP-Adresse</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td>{{ $log->created_at?->format('d.m.Y H:i:s') }}</td>
                            <td>{{ $log->user?->name ?? 'System' }}</td>
                            <td><span class="premium-code">{{ $log->action }}</span></td>
                            <td>{{ $log->entity ?: '—' }} #{{ $log->entity_id ?: '—' }}</td>
                            <td>{{ $log->ip_address ?: '—' }}</td>
                            <td>
                                @if ($log->properties)
                                    <details>
                                        <summary>anzeigen</summary>
                                        <pre data-csp-style="s-fcccb10a">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </details>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="premium-muted">Keine Logs gefunden.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div data-csp-style="s-e9f7b175">
            {{ $logs->links() }}
        </div>
    </section>
</x-layouts.premium>