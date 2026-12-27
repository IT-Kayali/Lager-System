<x-section title="Angebote und Chargen">
    <x-setting-row id="offer-numbering" :action="route('settings.offer-numbering.update')" name="offer_number_start" label="Startwert für Angebotsnummern" :hint="'Nächste Nummern zählen ab '.$offerNumberPreview.' weiter. Buchstaben davor sind möglich, am Ende stehen Ziffern. Vorhandene Nummern bleiben unverändert.'">
        <input id="offer_number_start" name="offer_number_start" type="text" maxlength="30" class="in num right" value="{{ old('offer_number_start', $offerNumberStart) }}" autocomplete="off" required>
    </x-setting-row>
    <x-setting-row id="batch-expiry" :action="route('settings.batch-expiry.update')" name="default_batch_expiry_months" label="Ablaufzeit neuer Chargen" hint="Vorschlag ab Wareneingang, je Charge änderbar. Das Datum sperrt weder Verkauf noch Warenausgang." unit="Monate">
        <input id="default_batch_expiry_months" name="default_batch_expiry_months" type="number" min="1" max="240" step="1" class="in num right" value="{{ old('default_batch_expiry_months', $defaultBatchExpiryMonths) }}" required>
    </x-setting-row>
</x-section>
