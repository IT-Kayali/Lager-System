<x-layouts.premium :title="$user->name" :subtitle="$user->roleLabel()" :back="route('security.index')" back-label="Rechte & Sicherheit">
    <x-slot:actions>
        <a class="btn pri" href="{{ route('security.users.edit', $user) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
    </x-slot:actions>

    <div class="g2">
        <x-section title="Letzte Aktivitäten" sub="Zeile antippen zeigt alle Details">
            @forelse ($activities as $activity)
                <x-activity-row :activity="$activity" :user="false" />
            @empty
                <div class="empty">Noch keine Aktivitäten.</div>
            @endforelse
        </x-section>

        <x-section title="Benutzerdaten">
            <x-info label="Benutzername">{{ $user->username }}</x-info>
            <x-info label="E-Mail">{{ $user->email }}</x-info>
            <x-info label="Rolle">{{ $user->roleLabel() }}</x-info>
            <x-info label="Status"><x-status :tone="$user->is_active ? 'ok' : 'mute'">{{ $user->is_active ? 'Aktiv' : 'Gesperrt' }}</x-status></x-info>
            <x-info label="Erstellt">{{ $user->created_at?->format('d.m.Y') }}</x-info>
        </x-section>
    </div>
</x-layouts.premium>
