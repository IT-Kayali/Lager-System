<x-layouts.premium title="Benutzer bearbeiten" :subtitle="$user->name" :back="route('security.users.show', $user)" :back-label="$user->name">
    <form class="frm" method="POST" action="{{ route('security.users.update', $user) }}" data-dirty>
        @method('PUT')
        @include('pages.security.users._form')
    </form>
</x-layouts.premium>
