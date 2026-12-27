@php
    use App\Models\Offer;
    use App\Support\GermanNumber;
    use App\Support\Ui;

    $signed = fn (mixed $amount): string => ((float) $amount > 0 ? '+' : '').Ui::money($amount);
    $billingAddress = Ui::address($customer, 'billing_') ?: trim((string) $customer->billing_address);
    $deliveryAddress = Ui::address($customer, 'delivery_') ?: trim((string) $customer->delivery_address);
@endphp

<x-layouts.premium :title="$customer->company_name" :subtitle="collect([$customer->contact_person, $customer->customer_number])->filter()->implode(', ')" :back="route('customers.index')" back-label="Kunden">
    <x-slot:actions>
        <a class="btn" href="{{ route('customers.export', $customer) }}"><i class="bi bi-download" aria-hidden="true"></i>Exportieren</a>
        <a class="btn" href="{{ route('customers.edit', $customer) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
        <a class="btn pri" href="{{ route('offers.create', ['customer_id' => $customer->id]) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Neues Angebot</a>
    </x-slot:actions>

    <x-kpis :items="[
        ['label' => 'Warenwert erledigt', 'value' => Ui::money($customerRevenue), 'tone' => 'stats', 'icon' => 'bar-chart', 'note' => $selectedRevenueYear === 'all' ? 'Gesamter Zeitraum' : 'Jahr '.$selectedRevenueYear],
        ['label' => 'Bestellungen', 'value' => $offers->total(), 'tone' => 'offers', 'icon' => 'receipt', 'note' => $completedSalesCount.' davon erledigt'],
        ['label' => 'Kundenkonto', 'value' => $signed($walletBalance), 'tone' => $walletBalance < 0 ? 'critical' : 'ok', 'icon' => 'currency-euro', 'note' => $walletBalance > 0 ? 'Guthaben im Plus' : ($walletBalance < 0 ? 'Kunde ist im Minus' : 'Konto ausgeglichen')],
        ['label' => 'Kundengruppe', 'value' => $customer->group?->name ?? '—', 'tone' => 'customers', 'icon' => 'people'],
    ]" />

    <div class="g2">
        <div class="stack">
            <x-section title="Bestellhistorie">
                @if ($offers->isNotEmpty())
                    <table class="list">
                        <thead><tr><th>Bestellung</th><th>Status</th><th class="right">Gesamt</th><th class="dc">Dokumente</th><th><span class="vh">Aktionen</span></th></tr></thead>
                        <tbody>
                            @foreach ($offers as $offer)
                                <tr>
                                    <td class="m"><a class="rl" href="{{ route('offers.show', $offer) }}" data-row-link="Angebot {{ $offer->offer_number }} öffnen"><b class="num">{{ $offer->offer_number }}</b></a><small>{{ $offer->created_at?->format('d.m.Y') }}, {{ $offer->items_count }} {{ $offer->items_count === 1 ? 'Position' : 'Positionen' }}@if ($offer->status === Offer::STATUS_OFFER && $offer->reserved_until)<br>Reserviert bis {{ $offer->reserved_until->format('d.m.Y, H:i') }}@endif</small></td>
                                    <td><x-offer-status :status="$offer->status" /></td>
                                    <td class="right num"><b>{{ Ui::money($offer->vat_rate !== null ? $offer->documentAmounts()['total'] : $offer->total) }}</b></td>
                                    <td class="dc"><span><a class="btn ic plain" href="{{ route('offers.pdf', ['offer' => $offer, 'type' => 'offer']) }}" target="_blank" rel="noopener" title="Angebot PDF" aria-label="Angebot PDF zu {{ $offer->offer_number }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i></a></span></td>
                                    <td class="act">@include('pages.offers._menu', ['offer' => $offer])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($offers->hasPages())
                        {{ $offers->links() }}
                    @endif
                @else
                    <div class="empty">Für diesen Kunden gibt es noch keine Angebote oder Rechnungen.</div>
                @endif
            </x-section>

            @include('pages.customers._revenue')

            <x-section title="Guthaben-Historie">
                @if ($walletTransactions->isNotEmpty())
                    <table>
                        <thead><tr><th>Buchung</th><th class="md">Angebot</th><th class="md">Mitarbeiter</th><th class="right">Betrag</th><th class="right">Saldo</th></tr></thead>
                        <tbody>
                            @foreach ($walletTransactions as $transaction)
                                @php($transactionLabel = $transactionLabels[$transaction->type] ?? $transaction->type)
                                <tr tabindex="0" data-pv="{{ json_encode(['t' => 'Guthaben-Buchung', 'r' => [['Art', $transactionLabel], ['Betrag', $signed($transaction->amount)], ['Saldo danach', $signed($transaction->balance_after)], ['Datum', $transaction->created_at?->format('d.m.Y, H:i')], ['Mitarbeiter', $transaction->user?->name ?: 'System'], ['Angebot', $transaction->offer?->offer_number], ['Notiz', $transaction->note]]], JSON_UNESCAPED_UNICODE) }}">
                                    <td><b>{{ $transactionLabel }}</b><small>{{ $transaction->created_at?->format('d.m.Y') }}, {{ Str::limit($transaction->note, 60) }}</small></td>
                                    <td class="md num">@if ($transaction->offer)<a class="ul" href="{{ route('offers.show', $transaction->offer) }}">{{ $transaction->offer->offer_number }}</a>@else—@endif</td>
                                    <td class="md">{{ $transaction->user?->name ?: 'System' }}</td>
                                    <td class="right num {{ $transaction->amount < 0 ? 'neg-g' : 'pos-g' }}">{{ $signed($transaction->amount) }}</td>
                                    <td class="right num">{{ $signed($transaction->balance_after) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($walletTransactions->hasPages())
                        {{ $walletTransactions->links() }}
                    @endif
                @else
                    <div class="empty">Noch keine Guthaben-Buchungen vorhanden.</div>
                @endif
            </x-section>
        </div>

        <div class="stack">
            @if (filled($customer->notes))
                <x-section title="Kundenhinweis"><div class="row"><span class="g pw">{{ $customer->notes }}</span></div></x-section>
            @endif

            <x-section title="Kontakt">
                <x-info label="E-Mail"><x-contact only="email" :email="$customer->email" /></x-info>
                <x-info label="WhatsApp"><x-contact only="phone" :phone="$customer->phone" :country-code="$customer->phone_country_code" /></x-info>
                <x-info label="USt-Nummer">{{ $customer->vat_number }}</x-info>
                <div class="row"><span class="g v">Kundengruppe</span><x-customer-group-badge :group="$customer->group" /></div>
                <x-info label="Rechnungsadresse">{{ $billingAddress }}</x-info>
                <x-info label="Lieferadresse">{{ $deliveryAddress }}</x-info>
                @if (filled($customer->delivery_note_instruction))
                    <x-info label="Hinweis Lieferschein">{{ $customer->delivery_note_instruction }}</x-info>
                @endif
            </x-section>

            <x-section title="Guthaben manuell buchen" sub="Der angemeldete Mitarbeiter wird gespeichert">
                <form class="pad stack" method="POST" action="{{ route('customers.wallet-transactions.store', $customer) }}" data-dirty>
                    @csrf
                    <x-field label="Art" for="wallet-direction" name="direction" required>
                        <select id="wallet-direction" name="direction" class="in no-tomselect" data-search="false" required>
                            <option value="credit" @selected(old('direction') !== 'debit')>Guthaben hinzufügen</option>
                            <option value="debit" @selected(old('direction') === 'debit')>Guthaben abziehen</option>
                        </select>
                    </x-field>
                    <x-field label="Betrag in €" for="wallet-amount" name="amount" required>
                        <input id="wallet-amount" name="amount" type="text" inputmode="decimal" class="in num" value="{{ old('amount') }}" placeholder="0,00" autocomplete="off" required>
                    </x-field>
                    <x-field label="Notiz" for="wallet-note" name="note" required>
                        <textarea id="wallet-note" name="note" rows="3" class="in" required placeholder="Grund der Buchung">{{ old('note') }}</textarea>
                    </x-field>
                    <button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>Buchung speichern</button>
                </form>
            </x-section>
        </div>
    </div>
</x-layouts.premium>
