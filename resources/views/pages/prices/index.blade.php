@php
    use App\Models\User;
    use App\Support\GermanNumber;
    use App\Support\Ui;

    $canEditPrices = (bool) auth()->user()?->hasRole([User::ROLE_MANAGER, User::ROLE_SALES]);
    $unit = Ui::unit($selectedProduct?->unit);
    $unitName = ['gram' => 'Gramm', 'liter' => 'Liter', 'piece' => 'Stück'][$selectedProduct?->unit] ?? 'Einheit';
    $range = fn ($tier): string => $tier->max_grams === null
        ? 'ab '.GermanNumber::quantity($tier->min_grams).' '.$unit
        : GermanNumber::quantity($tier->min_grams).' bis '.GermanNumber::quantity($tier->max_grams).' '.$unit;
@endphp

<x-layouts.premium title="Preise">
    <x-slot name="actions">
        <button type="button" class="btn" data-dialog-open="price-excel"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i>Excel</button>
    </x-slot>

    @if ($errors->any())
        <div class="note w" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span><b>Bitte prüfe die Preisangaben.</b>@foreach ($errors->all() as $error)<span class="zl">{{ $error }}</span>@endforeach</span></div>
    @endif

    <div class="tools">
        <form class="pwahl" method="GET" action="{{ route('prices.index') }}">
            <input type="hidden" name="customer_group_id" value="{{ $allGroups ? 'all' : $selectedGroup?->id }}">
            <select name="product_id" class="in" data-auto-submit aria-label="Produkt suchen und auswählen">
                @forelse ($products as $product)
                    <option value="{{ $product->id }}" @selected($selectedProduct?->id === $product->id)>{{ $product->name }}</option>
                @empty
                    <option value="">Noch keine Produkte vorhanden</option>
                @endforelse
            </select>
            <noscript><button class="btn" type="submit">Anzeigen</button></noscript>
        </form>
        @if ($selectedProduct && $groups->isNotEmpty())
            <div class="seg farb" role="group" aria-label="Kundengruppe">
                @if ($groups->count() > 1)
                    <a href="{{ route('prices.index', ['product_id' => $selectedProduct->id, 'customer_group_id' => 'all']) }}" @if ($allGroups) aria-current="true" @endif>Alle Gruppen</a>
                @endif
                @foreach ($groups as $group)
                    <a class="fc {{ $group->colorClass() }}" href="{{ route('prices.index', ['product_id' => $selectedProduct->id, 'customer_group_id' => $group->id]) }}" @if (! $allGroups && $selectedGroup?->id === $group->id) aria-current="true" @endif>{{ $group->name }}</a>
                @endforeach
            </div>
        @endif
    </div>

    @if (! $selectedProduct)
        <div class="panel"><div class="empty">Bitte zuerst ein Produkt anlegen.</div></div>
    @elseif (! $selectedGroup)
        <div class="panel"><div class="empty">Bitte zuerst eine Kundengruppe anlegen.</div></div>
    @else
        <form method="POST" action="{{ route('prices.update') }}" id="pricing-form" data-dirty @if ($allGroups) data-apply-all-groups data-group-count="{{ $groups->count() }}" @endif>
            @csrf
            @method('PUT')
            <input type="hidden" name="product_id" value="{{ $selectedProduct->id }}">
            <input type="hidden" name="customer_group_id" value="{{ $selectedGroup->id }}">
            @if ($allGroups)
                <input type="hidden" name="apply_to_all_groups" value="1">
                <div @class(['note', 'w' => $groupsDiffer])>
                    <i class="bi bi-people" aria-hidden="true"></i>
                    <span><b>Alle Kundengruppen ({{ $groups->pluck('name')->implode(', ') }})</b><span class="zl">Beim Speichern werden die bisherigen Preise aller Gruppen für {{ $selectedProduct->name }} ersetzt.@if ($groupsDiffer) Die Gruppen haben aktuell unterschiedliche Preise, angezeigt werden die Werte von {{ $selectedGroup->name }}.@endif</span></span>
                </div>
            @endif

            @if ($usesPriceTiers)
                <x-section :title="$selectedProduct->name" :sub="collect([$selectedProduct->product_code, $allGroups ? 'Preise für alle Kundengruppen' : 'Preise für '.$selectedGroup->name, 'Preisstaffel der Kategorie'])->filter()->implode(', ')">
                    <table class="preise">
                        <thead><tr><th>Mengenbereich</th><th class="right">Preis je {{ $unitName }}</th></tr></thead>
                        <tbody>
                            @foreach ($tiers as $tier)
                                <tr>
                                    <td><b class="num">{{ $range($tier) }}</b><small>Stufe {{ $tier->tier_label }}</small></td>
                                    <td class="right">
                                        <span class="uni"><input name="prices[{{ $tier->id }}]" placeholder="Nicht verkaufbar" type="text" inputmode="decimal" autocomplete="off" @class(['in num right', 'premium-invalid-field' => $errors->has('prices.'.$tier->id)]) aria-label="Preis {{ $range($tier) }}" value="{{ old('prices.' . $tier->id, $tier->price === null ? '' : GermanNumber::format($tier->price, 5)) }}" @readonly(! $canEditPrices)><em>€</em></span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-section>
            @else
                @php
                    $oldRules = old('rules');
                        $rulesForForm = $oldRules !== null
                            ? collect($oldRules)
                            : $manualRules->map(fn ($rule) => [
                                'min_quantity' => GermanNumber::input($rule->min_quantity),
                                'max_quantity' => $rule->max_quantity !== null ? GermanNumber::input($rule->max_quantity) : '',
                                'price' => $rule->price === null ? '' : GermanNumber::format($rule->price, 5),
                                'label' => $rule->label,
                            ]);

                        if ($rulesForForm->isEmpty()) {
                            $rulesForForm = collect([[
                                'min_quantity' => '1',
                                'max_quantity' => '',
                                'price' => '',
                                'label' => '',
                            ]]);
                        }
                @endphp
                <x-section :title="$selectedProduct->name" :sub="collect([$selectedProduct->product_code, $allGroups ? 'Mengenregeln für alle Kundengruppen' : 'Mengenregeln für '.$selectedGroup->name])->filter()->implode(', ')">
                    <div class="pad" data-manual-price-rules-runtime>
                        <div id="manual-price-rules" class="stack">
                            @foreach ($rulesForForm as $index => $rule)
                                <div class="rw vier" data-price-rule>
                                    <label><span>Von ({{ $unit }})</span><input name="rules[{{ $index }}][min_quantity]" type="number" step="0.001" min="0.001" class="in num" value="{{ $rule['min_quantity'] ?? '' }}" required></label>
                                    <label><span>Bis ({{ $unit }})</span><input name="rules[{{ $index }}][max_quantity]" type="number" step="0.001" min="0.001" class="in num" value="{{ $rule['max_quantity'] ?? '' }}" placeholder="unbegrenzt"></label>
                                    <label><span>Preis je {{ $unitName }} (€)</span><input name="rules[{{ $index }}][price]" type="text" inputmode="decimal" autocomplete="off" class="in num" value="{{ $rule['price'] ?? '' }}" placeholder="Nicht verkaufbar"></label>
                                    <label><span>Bezeichnung (optional)</span><input name="rules[{{ $index }}][label]" class="in" maxlength="100" value="{{ $rule['label'] ?? '' }}" placeholder="z. B. Kartonpreis"></label>
                                    <button type="button" class="btn ic plain bad remove-price-rule" title="Regel entfernen" aria-label="Regel entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                </div>
                            @endforeach
                        </div>
                        <template id="manual-price-rule-template">
                            <div class="rw vier" data-price-rule>
                                <label><span>Von ({{ $unit }})</span><input data-name="min_quantity" type="number" step="0.001" min="0.001" class="in num" required></label>
                                <label><span>Bis ({{ $unit }})</span><input data-name="max_quantity" type="number" step="0.001" min="0.001" class="in num" placeholder="unbegrenzt"></label>
                                <label><span>Preis je {{ $unitName }} (€)</span><input data-name="price" type="text" inputmode="decimal" autocomplete="off" class="in num" placeholder="Nicht verkaufbar"></label>
                                <label><span>Bezeichnung (optional)</span><input data-name="label" class="in" maxlength="100" placeholder="z. B. Kartonpreis"></label>
                                <button type="button" class="btn ic plain bad remove-price-rule" title="Regel entfernen" aria-label="Regel entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            </div>
                        </template>
                        <div class="fact"><button type="button" class="btn" id="add-price-rule"><i class="bi bi-plus-lg" aria-hidden="true"></i>Mengenregel hinzufügen</button></div>
                        <p class="hint">Leeres Feld „Bis“ bedeutet unbegrenzt. Beispiel: 1 bis 5 {{ $unit }} zu 3,00 €, ab 6 {{ $unit }} zu 2,70 €.</p>
                    </div>
                </x-section>
            @endif

            @if ($canEditPrices)
                <div class="save"><button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>Preise speichern{{ $allGroups ? ' (alle Kundengruppen)' : '' }}</button></div>
            @else
                <p class="hint">Du kannst Preise sehen, aber nicht ändern.</p>
            @endif
        </form>
    @endif

    <dialog id="price-excel" aria-labelledby="price-excel-title">
        <h2 id="price-excel-title">Preise per Excel</h2>
        <form method="GET" action="{{ route('prices.excel.export') }}">
            <x-field label="Kundengruppe" for="price-excel-group" name="customer_group_id">
                <select id="price-excel-group" name="customer_group_id" class="in no-tomselect">
                    <option value="all" @selected($allGroups)>Alle Kundengruppen</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}" @selected(! $allGroups && $selectedGroup?->id === $group->id)>{{ $group->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Format" for="price-excel-format" name="format">
                <select id="price-excel-format" name="format" class="in no-tomselect">
                    <option value="compact">Kompakt, je Einheit ein Blatt</option>
                    <option value="standard">Standard, eine Zeile je Preis</option>
                </select>
            </x-field>
            <div class="stack mt">
                <button type="submit" class="btn"><i class="bi bi-download" aria-hidden="true"></i>Preise exportieren</button>
                <button type="submit" class="btn" formaction="{{ route('prices.excel.template') }}"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>Leere Vorlage herunterladen</button>
                @if ($canEditPrices)<a class="btn" href="{{ route('prices.excel.import.form') }}"><i class="bi bi-upload" aria-hidden="true"></i>Preise importieren</a>@endif
            </div>
        </form>
        <div class="a"><button type="button" class="btn" data-dialog-close="price-excel">Schließen</button></div>
    </dialog>

    @if ($selectedProduct && $selectedGroup && ! $usesPriceTiers)
        <script src="{{ \App\Support\AssetVersion::url(asset('js/manual-price-rules-runtime.js')) }}" defer></script>
    @endif
    @if ($selectedProduct && $selectedGroup && $allGroups)
        <script src="{{ \App\Support\AssetVersion::url(asset('js/price-apply-all-runtime.js')) }}" defer></script>
    @endif
</x-layouts.premium>
