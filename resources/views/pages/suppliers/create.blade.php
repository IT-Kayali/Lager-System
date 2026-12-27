<x-layouts.premium title="Neuer Lieferant" :back="route('suppliers.index')" back-label="Lieferanten">
    <form class="one" method="POST" action="{{ route('suppliers.store') }}" data-dirty>
        @include('pages.suppliers._form')
    </form>
</x-layouts.premium>
