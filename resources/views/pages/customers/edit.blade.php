@php($toList = (bool) auth()->user()?->isCrm())

<x-layouts.premium title="Kunde bearbeiten" :subtitle="collect([$customer->company_name, $customer->customer_number])->filter()->implode(', ')" :back="$toList ? route('customers.index') : route('customers.show', $customer)" :back-label="$toList ? 'Kunden' : $customer->company_name">
    <form method="POST" action="{{ route('customers.update', $customer) }}" data-dirty>
        @method('PUT')
        @include('pages.customers._form')
    </form>
</x-layouts.premium>
