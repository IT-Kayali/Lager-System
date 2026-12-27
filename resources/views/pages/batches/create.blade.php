<x-layouts.premium title="Neue Charge" :back="route('batches.index')" back-label="Chargen & FIFO">
    <form method="POST" action="{{ route('batches.store') }}" data-dirty>
        @include('pages.batches._form')
    </form>
</x-layouts.premium>
