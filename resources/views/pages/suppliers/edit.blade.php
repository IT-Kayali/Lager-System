<x-layouts.premium title="Lieferant bearbeiten" :subtitle="collect([$supplier->company_name, $supplier->supplier_number])->filter()->implode(', ')" :back="route('suppliers.show', $supplier)" :back-label="$supplier->company_name">
    <form class="one" method="POST" action="{{ route('suppliers.update', $supplier) }}" data-dirty>
        @method('PUT')
        @include('pages.suppliers._form')
    </form>
</x-layouts.premium>
