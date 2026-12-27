@php
    $filterActive = $search !== '' || $searchField !== 'all' || $exact;
@endphp

<x-layouts.premium title="Lieferanten">
    <x-slot:actions>
        <a class="btn pri" href="{{ route('suppliers.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Lieferant</a>
    </x-slot:actions>

    <x-list-tools
        :action="route('suppliers.index')"
        placeholder="Name, Nummer, Ansprechpartner"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'number' => 'Lieferantennummer', 'name' => 'Lieferant', 'contact' => 'Ansprechpartner', 'email' => 'E-Mail', 'phone' => 'Telefon', 'city' => 'Stadt']"
        :field="$searchField"
        :exact="$exact"
        :active="$filterActive"
    />

    <div class="panel" data-live>
        @if ($suppliers->isNotEmpty())
            <table class="list">
                <thead><tr><th class="nr">Nummer</th><th>Lieferant</th><th>Kontakt</th><th>Stadt</th><th class="right md">Produkte</th><th><span class="vh">Aktionen</span></th></tr></thead>
                <tbody>
                    @foreach ($suppliers as $supplier)
                        <tr>
                            <td class="nr num">{{ $supplier->supplier_number }}</td>
                            <td class="m"><a class="rl" href="{{ route('suppliers.show', $supplier) }}" data-row-link="{{ $supplier->company_name }} öffnen"><b>{{ $supplier->company_name }}</b></a><small><span class="nh">{{ $supplier->supplier_number }}@if ($supplier->contact_person), @endif</span>{{ $supplier->contact_person }}</small></td>
                            <td class="kt"><div class="kl"><x-contact :email="$supplier->email" :phone="$supplier->whatsapp ?: $supplier->phone" :country-code="$supplier->phone_country_code" /></div></td>
                            <td>{{ $supplier->city ?: '—' }}</td>
                            <td class="right num md">{{ $supplier->products_count }}</td>
                            <td class="act">
                                <x-menu label="Aktionen für {{ $supplier->company_name }}">
                                    <a href="{{ route('suppliers.show', $supplier) }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    <a href="{{ route('suppliers.edit', $supplier) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                    <hr>
                                    <form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" data-confirm="Lieferant „{{ $supplier->company_name }}“ wirklich löschen?|Das lässt sich nicht rückgängig machen.">
                                        @csrf
                                        @method('DELETE')
                                        <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                                    </form>
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <x-no-results :active="$filterActive" :action="route('suppliers.index')" title="Noch keine Lieferanten vorhanden." />
        @endif
        {{ $suppliers->links() }}
    </div>
</x-layouts.premium>
