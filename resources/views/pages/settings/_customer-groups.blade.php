@php
    $createHasErrors = $errors->getBag('customerGroupCreate')->any();
    $createValues = [
        'name' => $createHasErrors ? old('name') : '',
        'color' => $createHasErrors ? old('color', '#475569') : '#475569',
        'text_color' => $createHasErrors ? old('text_color', '#FFFFFF') : '#FFFFFF',
        'auto' => ! $createHasErrors || (string) old('text_color_auto', '1') === '1',
        'description' => $createHasErrors ? old('description') : '',
    ];
@endphp

<x-settings-page id="customer-groups" title="Kundengruppen" sub="Name und Farbe jeder Gruppe">
    <div class="g2">
        <x-section title="Vorhandene Gruppen" sub="Löschen geht erst, wenn kein Kunde mehr zugeordnet ist">
            @foreach ($customerGroups as $group)
                @php
                    $bag = 'customerGroupUpdate'.$group->id;
                    $hasErrors = $errors->getBag($bag)->any();
                    $values = [
                        'name' => $hasErrors ? old('name', $group->name) : $group->name,
                        'color' => $hasErrors ? old('color', $group->displayColor()) : $group->displayColor(),
                        'text_color' => $hasErrors ? old('text_color', $group->textColor()) : $group->textColor(),
                        'auto' => $hasErrors ? (string) old('text_color_auto', $group->usesAutomaticTextColor() ? '1' : '0') === '1' : $group->usesAutomaticTextColor(),
                        'description' => $hasErrors ? old('description', $group->description) : $group->description,
                    ];
                    $deleteLocked = $group->customers_count > 0 || $customerGroups->count() <= 1;
                @endphp
                <details class="zeile" @if ($hasErrors) open data-mit-fehler @endif>
                    <summary class="row"><span class="g"><x-customer-group-badge :group="$group" data-group-preview /><small>{{ $group->customers_count }} {{ $group->customers_count === 1 ? 'Kunde' : 'Kunden' }}</small></span><span class="btn ic plain" aria-hidden="true"><i class="bi bi-pencil"></i></span><span class="vh">{{ $group->name }} bearbeiten</span></summary>
                    <div class="pad stack">
                        <form class="stack" method="POST" action="{{ route('customer-groups.update', $group) }}" data-customer-group-editor>
                            @csrf
                            @method('PUT')
                            @include('pages.settings._customer-group-fields', ['key' => $group->id])
                            <div class="fact"><button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>Änderungen speichern</button></div>
                        </form>
                        <form method="POST" action="{{ route('customer-groups.destroy', $group) }}" data-confirm="Kundengruppe {{ $group->name }} wirklich löschen?">
                            @csrf
                            @method('DELETE')
                            <button class="btn bad" type="submit" @disabled($deleteLocked)><i class="bi bi-trash" aria-hidden="true"></i>Gruppe löschen</button>
                            @if ($group->customers_count > 0)
                                <p class="hint">Löschen ist gesperrt, solange Kunden dieser Gruppe zugeordnet sind.</p>
                            @elseif ($customerGroups->count() <= 1)
                                <p class="hint">Die letzte Kundengruppe kann nicht gelöscht werden.</p>
                            @endif
                        </form>
                    </div>
                </details>
            @endforeach
        </x-section>

        <x-section title="Neue Gruppe">
            <form class="pad stack" method="POST" action="{{ route('customer-groups.store') }}" data-customer-group-editor @if ($createHasErrors) data-mit-fehler @endif>
                @csrf
                @include('pages.settings._customer-group-fields', ['key' => 'neu', 'bag' => 'customerGroupCreate', 'values' => $createValues])
                <p class="hint">Vorschau: <span class="st gr" data-group-preview>Neue Gruppe</span></p>
                <div class="fact"><button class="btn pri" type="submit"><i class="bi bi-plus-lg" aria-hidden="true"></i>Gruppe hinzufügen</button></div>
            </form>
        </x-section>
    </div>
</x-settings-page>
