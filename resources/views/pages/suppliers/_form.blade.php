@csrf

<div class="stack">
    <x-section title="Firma und Kontakt">
        <div class="pad fg">
            <x-field label="Firmenname / Lieferant" for="company_name" name="company_name" required>
                <input id="company_name" name="company_name" class="in" value="{{ old('company_name', $supplier->company_name) }}" autocomplete="off" required>
            </x-field>
            <x-field label="Ansprechpartner" for="contact_person" name="contact_person">
                <input id="contact_person" name="contact_person" class="in" value="{{ old('contact_person', $supplier->contact_person) }}" autocomplete="off">
            </x-field>
            <x-field label="E-Mail" for="email" name="email" full>
                <input id="email" name="email" type="email" class="in" value="{{ old('email', $supplier->email) }}" autocomplete="off">
            </x-field>
            <x-field label="Telefon / WhatsApp" for="phone" name="phone" full>
                <div class="tel">
                    <x-country-code-select name="phone_country_code" :selected="$supplier->phone_country_code ?: '+49|DE'" />
                    <input id="phone" name="phone" type="tel" inputmode="tel" class="in" value="{{ old('phone', $supplier->phone) }}" placeholder="Telefonnummer ohne Vorwahl" autocomplete="off">
                </div>
                @error('phone_country_code')<p class="er" role="alert">{{ $message }}</p>@enderror
            </x-field>
        </div>
    </x-section>

    <x-section title="Adresse">
        <div class="pad fg">
            @foreach (['street' => 'Straße', 'house_number' => 'Hausnummer', 'postal_code' => 'PLZ', 'city' => 'Stadt'] as $addressField => $label)
                <x-field :label="$label" :for="$addressField" :name="$addressField">
                    <input id="{{ $addressField }}" name="{{ $addressField }}" class="in" value="{{ old($addressField, $supplier->{$addressField}) }}">
                </x-field>
            @endforeach
            <x-field label="Land" for="country" name="country" full>
                <input id="country" name="country" class="in" value="{{ old('country', $supplier->country ?: 'Deutschland') }}">
            </x-field>
        </div>
    </x-section>

    <x-section title="Notizen">
        <div class="pad">
            <x-field label="Notizen (optional)" for="notes" name="notes">
                <textarea id="notes" name="notes" rows="4" class="in">{{ old('notes', $supplier->notes) }}</textarea>
            </x-field>
        </div>
    </x-section>
</div>

<x-save-bar :cancel="$supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index')" :label="$supplier->exists ? 'Änderungen speichern' : 'Lieferant anlegen'" />
