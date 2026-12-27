@php
    use App\Models\User;
    use App\Support\ActivityLogPresenter;
    use App\Support\ListFilters;

    $userFilterActive = $userFilters['search'] !== '' || $userFilters['field'] !== 'all' || $userFilters['exact'] || $userFilters['role'] !== '' || $userFilters['status'] !== '';
    $logFilterActive = collect($filters)->contains(fn ($value) => $value !== '');
@endphp

<x-layouts.premium title="Rechte & Sicherheit">
    <x-slot:actions>
        <a class="btn pri" href="{{ route('security.users.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Benutzer</a>
    </x-slot:actions>

    <x-list-tools
        :action="route('security.index')"
        placeholder="Name, Benutzername oder E-Mail"
        :search="$userFilters['search']"
        :fields="['all' => 'Alle Felder', 'name' => 'Name', 'username' => 'Benutzername', 'email' => 'E-Mail']"
        :field="$userFilters['field']"
        :exact="$userFilters['exact']"
        :segment="$userFilters['status']"
        :segments="[
            ['value' => '', 'label' => 'Alle', 'count' => array_sum($statusCounts)],
            ['value' => 'active', 'label' => 'Aktiv', 'count' => $statusCounts['active'], 'tone' => 'ok'],
            ['value' => 'inactive', 'label' => 'Gesperrt', 'count' => $statusCounts['inactive'], 'tone' => 'mute'],
        ]"
        :active="$userFilterActive || $logFilterActive"
    >
        <x-filter-select name="role" all="Alle Rollen" :options="User::ROLE_LABELS" :value="$userFilters['role']" />
    </x-list-tools>

    <div class="panel" data-live>
        @if ($userList['rows']->isNotEmpty())
            <table class="list">
                <thead><tr><th>Benutzer</th><th>Rolle</th><th class="md">Erstellt</th><th class="md">Status</th><th><span class="vh">Aktionen</span></th></tr></thead>
                <tbody>
                    @foreach ($userList['rows'] as $user)
                        <tr @class(['aus' => ! $user->is_active])>
                            <td class="m"><a class="rl" href="{{ route('security.users.show', $user) }}" data-row-link="{{ $user->name }} öffnen"><b>{{ $user->name }}</b></a><small>{{ collect([$user->username, $user->email])->filter()->implode(', ') }}</small></td>
                            <td>{{ $user->roleLabel() }}</td>
                            <td class="md num">{{ $user->created_at?->format('d.m.Y') }}</td>
                            <td class="md"><x-status :tone="$user->is_active ? 'ok' : 'mute'">{{ $user->is_active ? 'Aktiv' : 'Gesperrt' }}</x-status></td>
                            <td class="act">
                                <x-menu label="Aktionen für {{ $user->name }}">
                                    <a href="{{ route('security.users.show', $user) }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    <a href="{{ route('security.users.edit', $user) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                    @if ($user->id !== auth()->id())
                                        <hr>
                                        <form method="POST" action="{{ route('security.users.destroy', $user) }}" data-confirm="Benutzer „{{ $user->name }}“ wirklich löschen?|Das lässt sich nicht rückgängig machen.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                                        </form>
                                    @endif
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <x-no-results active :action="route('security.index')" />
        @endif
    </div>

    <x-section class="mt" title="Aktivitätsprotokoll" sub="Zeile antippen zeigt alle Details">
        <form class="pad fgrid" method="GET" action="{{ route('security.index') }}" role="search" aria-label="Protokoll filtern" data-live-form>
            <input class="in" type="search" name="action" value="{{ $filters['action'] }}" placeholder="Aktion suchen" aria-label="Aktion suchen" autocomplete="off" maxlength="255">
            <x-filter-select name="entity" all="Alle Bereiche" :options="$entities->mapWithKeys(fn ($entity) => [$entity => ActivityLogPresenter::ENTITY_LABELS[$entity] ?? $entity])" :value="$filters['entity']" />
            <x-filter-select name="user_id" all="Alle Benutzer" :options="$users->pluck('name', 'id')" :value="$filters['user_id']" />
            <x-filter-select name="period" all="Alle Zeiten" :options="ListFilters::PERIODS" :value="$filters['period']" />
        </form>
        <div class="lv" data-live>
            @if ($logs->isNotEmpty())
                <table>
                    <thead><tr><th>Aktion</th><th class="md">Benutzer</th><th class="lg">IP-Adresse</th><th class="right">Zeit</th></tr></thead>
                    <tbody>
                        @foreach ($logRows as $index => $row)
                            <tr data-pv="{{ json_encode($row['preview'], JSON_UNESCAPED_UNICODE) }}" tabindex="0">
                                <td><b>{{ $row['action'] }}</b><small>{{ $row['subject'] }}</small></td>
                                <td class="md">{{ $row['user'] }}</td>
                                <td class="lg num">{{ $logs[$index]->ip_address ?: '—' }}</td>
                                <td class="right num nowrap">{{ $row['time'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <x-no-results :active="$logFilterActive" :action="route('security.index')" title="Noch keine Einträge." />
            @endif
            {{ $logs->links() }}
        </div>
    </x-section>
</x-layouts.premium>
