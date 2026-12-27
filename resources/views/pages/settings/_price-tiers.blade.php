@php
    $submittedTiers = old('tiers');
    $tierRows = is_array($submittedTiers)
        ? collect($submittedTiers)
        : \App\Models\PriceTierDefinition::query()->ordered()->get()->map(fn ($tier) => [
            'id' => $tier->id,
            'label' => $tier->label,
            'min_grams' => $tier->min_grams,
            'max_grams' => $tier->max_grams,
        ]);
    $nextTierIndex = ((int) $tierRows->keys()->map(fn ($key) => (int) $key)->max()) + 1;
@endphp

<x-settings-page id="price-tiers" title="Preisstaffeln" sub="Preisstufen für alle Kategorien mit Preisstaffeln">
    <form id="price-tier-form" method="POST" action="{{ route('price-tiers.update') }}" data-dirty data-price-tiers-runtime data-next-index="{{ $nextTierIndex }}">
        @csrf
        @method('PUT')
        <x-section title="Mengenbereiche" sub="Die Bereiche müssen direkt aneinander anschließen. Bestehende Preise bleiben beim Bearbeiten erhalten.">
            <div class="pad">
                @error('tiers')<div class="note w" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>{{ $message }}</span></div>@enderror
                <div id="price-tier-rows" class="stack">
                    @foreach ($tierRows as $index => $tier)
                        <div class="rw vier" data-price-tier-row>
                            <input type="hidden" name="tiers[{{ $index }}][id]" value="{{ $tier['id'] ?? '' }}">
                            <label><span>Bezeichnung</span><input name="tiers[{{ $index }}][label]" class="in" maxlength="100" value="{{ $tier['label'] ?? '' }}" placeholder="z. B. 250g" data-tier-label required></label>
                            <label><span>Von (g)</span><input name="tiers[{{ $index }}][min_grams]" type="number" min="1" step="1" class="in num" value="{{ $tier['min_grams'] ?? '' }}" data-tier-min required></label>
                            <label><span>Bis (g)</span><input name="tiers[{{ $index }}][max_grams]" type="number" min="1" step="1" class="in num" value="{{ $tier['max_grams'] ?? '' }}" placeholder="Leer = unendlich" data-tier-max></label>
                            <span class="v num ber" data-tier-range>{{ filled($tier['max_grams'] ?? null) ? ($tier['min_grams'] ?? '–').'–'.$tier['max_grams'].' Gramm' : 'ab '.($tier['min_grams'] ?? '–').' Gramm' }}</span>
                            <button type="button" class="btn ic plain bad" data-remove-price-tier title="Preisstufe entfernen" aria-label="Preisstufe entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            @foreach (['label', 'min_grams', 'max_grams'] as $tierField)
                                @error("tiers.$index.$tierField")<p class="er" role="alert">{{ $message }}</p>@enderror
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="fact"><button class="btn" type="button" id="add-price-tier"><i class="bi bi-plus-lg" aria-hidden="true"></i>Preisstufe hinzufügen</button></div>
                <p class="hint">Nur bei der letzten Stufe darf „Bis“ leer bleiben, sie gilt dann ohne Obergrenze.</p>
            </div>
        </x-section>
        <div class="save"><a class="btn" href="#uebersicht">Abbrechen</a><button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>Alle Preisstufen speichern</button></div>
    </form>
</x-settings-page>

<template id="price-tier-row-template">
    <div class="rw vier" data-price-tier-row>
        <input type="hidden" data-field="id" value="">
        <label><span>Bezeichnung</span><input class="in" maxlength="100" placeholder="z. B. 5000g+" data-field="label" data-tier-label required></label>
        <label><span>Von (g)</span><input type="number" min="1" step="1" class="in num" data-field="min_grams" data-tier-min required></label>
        <label><span>Bis (g)</span><input type="number" min="1" step="1" class="in num" placeholder="Leer = unendlich" data-field="max_grams" data-tier-max></label>
        <span class="v num ber" data-tier-range>ab – Gramm</span>
        <button type="button" class="btn ic plain bad" data-remove-price-tier title="Preisstufe entfernen" aria-label="Preisstufe entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
    </div>
</template>

<script src="{{ \App\Support\AssetVersion::url(asset('js/price-tiers-runtime.js')) }}" defer></script>
