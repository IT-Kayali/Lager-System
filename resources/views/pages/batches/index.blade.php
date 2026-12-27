@php
    $filterActive = $search !== '' || $searchField !== 'all' || $exact || $category || $state !== '';
@endphp

<x-layouts.premium title="Chargen & FIFO">
    <x-slot:actions>
        <x-menu label="Weitere Aktionen" :plain="false">
            <a href="{{ route('batches.fifo-out.form') }}"><i class="bi bi-box-arrow-up" aria-hidden="true"></i>Menge abbuchen (FIFO)</a>
            <hr>
            <a href="{{ route('batches.excel.export') }}"><i class="bi bi-download" aria-hidden="true"></i>Excel exportieren</a>
            <a href="{{ route('batches.excel.import.form') }}"><i class="bi bi-upload" aria-hidden="true"></i>Excel importieren</a>
        </x-menu>
        <a class="btn pri" href="{{ route('batches.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Charge</a>
    </x-slot:actions>

    <x-list-tools
        :action="route('batches.index')"
        placeholder="Charge, Produkt, Code, Fake Name"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'batch' => 'Batchnummer', 'product' => 'Produkt', 'code' => 'Code-Nummer', 'manufacturer' => 'Fake Name']"
        :field="$searchField"
        :exact="$exact"
        :segment="$state"
        :segments="[
            ['value' => '', 'label' => 'Alle', 'count' => $stateCounts['']],
            ['value' => 'soon', 'label' => 'Läuft bald ab', 'count' => $stateCounts['soon'], 'tone' => 'warn'],
            ['value' => 'expired', 'label' => 'Abgelaufen', 'count' => $stateCounts['expired'], 'tone' => 'bad'],
            ['value' => 'empty', 'label' => 'Ausgebucht', 'count' => $stateCounts['empty'], 'tone' => 'mute'],
        ]"
        :active="$filterActive"
    >
        <x-filter-select name="category" all="Alle Kategorien" :options="$categories" :value="$category" />
    </x-list-tools>

    <div class="panel" data-live>
        @if ($batches->isNotEmpty())
            <table class="list">
                <thead><tr><th>Charge</th><th class="md">Wareneingang</th><th>Ablauf</th><th class="lg">FIFO</th><th class="right">Menge</th><th><span class="vh">Aktionen</span></th></tr></thead>
                <tbody>
                    @foreach ($batches as $batch)
                        @php($empty = (float) $batch->quantity <= 0)
                        <tr @class(['aus' => $empty])>
                            <td class="m"><a class="rl" href="{{ route('batches.show', $batch) }}" data-row-link="Charge {{ $batch->batch_number }} öffnen"><b>{{ $batch->product?->name ?: '—' }}</b></a><small class="num">{{ $batch->batch_number }}</small></td>
                            <td class="md num">{{ $batch->received_at?->format('d.m.Y') ?: '—' }}</td>
                            <td>@if ($batch->expires_at)<x-status :tone="$batch->expiryTone()">{{ $batch->expires_at->format('d.m.Y') }}</x-status>@else—@endif</td>
                            <td class="lg">@if ($empty)<x-status tone="mute" title="Vollständig ausgebucht, bleibt als Nachweis erhalten">Ausgebucht</x-status>@else<x-status tone="info">Ältere zuerst</x-status>@endif</td>
                            <td class="right num">{{ \App\Support\Ui::quantity($batch->quantity, $batch->product?->unit) }}</td>
                            <td class="act">
                                <x-menu label="Aktionen für Charge {{ $batch->batch_number }}">
                                    <a href="{{ route('batches.show', $batch) }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    <a href="{{ route('batches.edit', $batch) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                    <hr>
                                    <form method="POST" action="{{ route('batches.destroy', $batch) }}" data-confirm="Charge {{ $batch->batch_number }} wirklich löschen?|Das lässt sich nicht rückgängig machen.">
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
            <x-no-results :active="$filterActive" :action="route('batches.index')" title="Noch keine Chargen vorhanden." />
        @endif
        {{ $batches->links() }}
    </div>
</x-layouts.premium>
