@php
    $address = \App\Support\Ui::address($supplier);
@endphp

<x-layouts.premium :title="$supplier->company_name" :subtitle="$supplier->supplier_number" :back="route('suppliers.index')" back-label="Lieferanten">
    <x-slot:actions>
        <x-menu label="Weitere Aktionen" :plain="false">
            <form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" data-confirm="Lieferant „{{ $supplier->company_name }}“ wirklich löschen?|Das lässt sich nicht rückgängig machen.">
                @csrf
                @method('DELETE')
                <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
            </form>
        </x-menu>
        <a class="btn" href="{{ route('suppliers.edit', $supplier) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
        <a class="btn pri" href="{{ route('products.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Produkt hinzufügen</a>
    </x-slot:actions>

    <div class="g2">
        <x-product-rows title="Zugehörige Produkte" :products="$products" empty="Diesem Lieferanten sind noch keine Produkte zugeordnet." />

        <div class="stack">
            <x-section title="Stammdaten">
                <x-info label="Ansprechpartner">{{ $supplier->contact_person }}</x-info>
                <x-info label="E-Mail"><x-contact only="email" :email="$supplier->email" /></x-info>
                <x-info label="WhatsApp"><x-contact only="phone" :phone="$supplier->whatsapp ?: $supplier->phone" :country-code="$supplier->phone_country_code" /></x-info>
                @if (filled($supplier->phone) && filled($supplier->whatsapp) && $supplier->phone !== $supplier->whatsapp)
                    <x-info label="Telefon">{{ $supplier->phone }}</x-info>
                @endif
            </x-section>
            <x-section title="Adresse"><div class="row"><span @class(['g pw', 'v' => $address === ''])>{{ $address !== '' ? $address : 'Keine Adresse hinterlegt.' }}</span></div></x-section>
            @if (filled($supplier->notes ?? null))
                <x-section title="Notizen"><div class="row"><span class="g pw">{{ $supplier->notes }}</span></div></x-section>
            @endif
        </div>
    </div>
</x-layouts.premium>
