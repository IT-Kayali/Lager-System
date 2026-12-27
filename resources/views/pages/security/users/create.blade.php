<x-layouts.premium title="Benutzer hinzufügen" :back="route('security.index')" back-label="Rechte & Sicherheit">
    <form class="frm" method="POST" action="{{ route('security.users.store') }}" data-dirty>
        @include('pages.security.users._form')
    </form>
</x-layouts.premium>
