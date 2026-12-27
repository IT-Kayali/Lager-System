<x-layouts.premium title="Neuer Kunde" :back="route('customers.index')" back-label="Kunden">
    <form method="POST" action="{{ route('customers.store') }}" data-dirty>
        @include('pages.customers._form')
    </form>
</x-layouts.premium>
