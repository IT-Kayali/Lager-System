@php
    $crmCustomerCare = auth()->user()?->isCrm() ?? false;
    $filterActive = $search !== '' || $searchField !== 'all' || $exact || $selectedGroup !== '';
    $segments = [['value' => '', 'label' => 'Alle', 'count' => $totalCount]];
    foreach ($groups as $group) {
        $segments[] = ['value' => $group->slug, 'label' => $group->name, 'count' => $groupCounts[$group->slug] ?? 0, 'tone' => $group->colorClass()];
    }
@endphp

<x-layouts.premium title="Kunden">
    <x-slot:actions>
        @if (auth()->user()?->hasRole([\App\Models\User::ROLE_MANAGER, \App\Models\User::ROLE_SALES]))
            <x-menu label="Weitere Aktionen" :plain="false">
                <a href="{{ route('customers.excel.export') }}"><i class="bi bi-download" aria-hidden="true"></i>Excel exportieren</a>
                <a href="{{ route('customers.excel.import.form') }}"><i class="bi bi-upload" aria-hidden="true"></i>Excel importieren</a>
            </x-menu>
        @endif
        <a class="btn pri" href="{{ route('customers.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Kunde</a>
    </x-slot:actions>

    <x-list-tools
        :action="route('customers.index')"
        placeholder="Name, Nummer, E-Mail oder Telefon"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'number' => 'Kundennummer', 'name' => 'Kunde', 'email' => 'E-Mail', 'phone' => 'Telefon', 'city' => 'Stadt', 'vat' => 'USt-Nummer']"
        :field="$searchField"
        :exact="$exact"
        segment-name="group"
        :segment="$selectedGroup"
        :segments="$segments"
        :active="$filterActive"
    />

    <div class="panel" data-live>
        @if ($customers->isNotEmpty())
            <table class="list">
                <thead><tr><th class="nr">Nummer</th><th>Kunde</th><th>Gruppe</th><th>Kontakt</th><th class="md">Stadt</th><th class="xl">USt-Nummer</th><th><span class="vh">Aktionen</span></th></tr></thead>
                <tbody>
                    @foreach ($customers as $customer)
                        @php($city = $customer->billing_city ?: $customer->delivery_city ?: $customer->city ?: '—')
                        <tr @if ($crmCustomerCare) data-pv="{{ json_encode(\App\Support\CustomerPreview::for($customer), JSON_UNESCAPED_UNICODE) }}" tabindex="0" @endif>
                            <td class="nr num">{{ $customer->customer_number }}</td>
                            <td class="m">
                                <div class="cu">
                                    <span class="av t-c{{ $customer->id % 8 }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($customer->company_name, 0, 1)) }}</span>
                                    <div>
                                        @if ($crmCustomerCare)<b>{{ $customer->company_name }}</b>@else<a class="rl" href="{{ route('customers.show', $customer) }}" data-row-link="{{ $customer->company_name }} öffnen"><b>{{ $customer->company_name }}</b></a>@endif
                                        <small><span class="nh">{{ $customer->customer_number }}@if ($customer->contact_person), @endif</span>{{ $customer->contact_person }}</small>
                                        @if ($customer->notes)<small class="knt"><i class="bi bi-info-circle" aria-hidden="true"></i>{{ \Illuminate\Support\Str::limit($customer->notes, 60) }}</small>@endif
                                    </div>
                                </div>
                            </td>
                            <td><x-customer-group-badge :group="$customer->group" /></td>
                            <td class="kt eng"><div class="kl customer-contact-stack"><x-contact :email="$customer->email" :phone="$customer->phone" :country-code="$customer->phone_country_code" /></div></td>
                            <td class="md">{{ $city }}</td>
                            <td class="xl num">{{ $customer->vat_number ?: '—' }}</td>
                            <td class="act">
                                <x-menu label="Aktionen für {{ $customer->company_name }}">
                                    @unless ($crmCustomerCare)
                                        <a href="{{ route('customers.show', $customer) }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    @endunless
                                    <a href="{{ route('customers.edit', $customer) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                    @unless ($crmCustomerCare)
                                        <hr>
                                        <form method="POST" action="{{ route('customers.destroy', $customer) }}" data-confirm="Kunde „{{ $customer->company_name }}“ wirklich löschen?|Das lässt sich nicht rückgängig machen.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                                        </form>
                                    @endunless
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <x-no-results :active="$filterActive" :action="route('customers.index')" title="Noch keine Kunden vorhanden." />
        @endif
        {{ $customers->links() }}
    </div>
</x-layouts.premium>
