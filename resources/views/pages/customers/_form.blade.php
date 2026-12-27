@php
    $addressOf = fn (string $prefix) => collect(['street', 'house_number', 'address_addition', 'postal_code', 'city', 'country'])
        ->map(fn ($part) => $customer->{$prefix.$part})->filter(fn ($value) => filled($value))->values()->all();
    $hasDifferentDeliveryAddress = old('delivery_address_different') !== null
        ? (bool) old('delivery_address_different')
        : ($errors->any() ? false : $addressOf('delivery_') !== $addressOf('billing_'));
    $selectedGroupId = (int) old('customer_group_id', $customer->customer_group_id);
@endphp

@csrf

<div class="g2">
    <div class="stack">
        <x-section title="Firma und Kontakt">
            <div class="pad fg">
                <x-field label="Firmenname" for="company_name" name="company_name" required>
                    <input id="company_name" name="company_name" class="in" value="{{ old('company_name', $customer->company_name) }}" autocomplete="off" required>
                </x-field>
                <x-field label="Kundenname" for="contact_person" name="contact_person">
                    <input id="contact_person" name="contact_person" class="in" value="{{ old('contact_person', $customer->contact_person) }}" placeholder="Ansprechpartner" autocomplete="off">
                </x-field>
                <x-field label="E-Mail" for="email" name="email">
                    <input id="email" name="email" type="email" class="in" value="{{ old('email', $customer->email) }}" autocomplete="off">
                </x-field>
                <x-field label="USt-Nummer" for="vat_number" name="vat_number">
                    <input id="vat_number" name="vat_number" class="in" value="{{ old('vat_number', $customer->vat_number) }}" autocomplete="off">
                </x-field>
                <x-field label="Telefon / WhatsApp" for="phone" name="phone" full>
                    <div class="tel">
                        <x-country-code-select name="phone_country_code" id="phone_country_code" :selected="$customer->phone_country_code ?: '+49|DE'" />
                        <input id="phone" name="phone" type="tel" inputmode="tel" class="in" value="{{ old('phone', $customer->phone) }}" placeholder="Telefonnummer ohne Vorwahl" autocomplete="off">
                    </div>
                    @error('phone_country_code')<p class="er" role="alert">{{ $message }}</p>@enderror
                </x-field>
            </div>
        </x-section>

        <x-section title="Rechnungsadresse">
            @include('pages.customers._address', ['prefix' => 'billing_'])
        </x-section>

        <section class="panel">
            <label class="row tg" for="delivery_address_different"><span class="g"><b>Abweichende Lieferadresse</b><small>Ohne Haken gilt die Rechnungsadresse auch als Lieferadresse</small></span><input id="delivery_address_different" name="delivery_address_different" type="checkbox" class="sw" value="1" data-customer-form-runtime @checked($hasDifferentDeliveryAddress)></label>
            <div id="delivery-address-card" class="pt" @unless ($hasDifferentDeliveryAddress) hidden @endunless>
                @include('pages.customers._address', ['prefix' => 'delivery_'])
            </div>
        </section>

        <x-section title="Hinweise">
            <div class="pad fg">
                <x-field label="Dauerhafter Lieferschein-Hinweis" for="delivery_note_instruction" name="delivery_note_instruction" hint="Steht automatisch auf jedem Lieferschein dieses Kunden." full>
                    <textarea id="delivery_note_instruction" name="delivery_note_instruction" rows="2" class="in" placeholder="z. B. Kunde braucht Karton ohne Logo">{{ old('delivery_note_instruction', $customer->delivery_note_instruction) }}</textarea>
                </x-field>
                <x-field label="Notizen (optional)" for="notes" name="notes" hint="Erscheint beim Erstellen eines Angebots als Kundenhinweis." full>
                    <textarea id="notes" name="notes" rows="3" class="in">{{ old('notes', $customer->notes) }}</textarea>
                </x-field>
            </div>
        </x-section>
    </div>

    <x-section title="Kundengruppe">
        <div class="pad f">
            <div class="ccs" role="radiogroup" aria-label="Kundengruppe">
                @foreach ($groups as $group)
                    <label class="cc"><input class="chk" type="radio" name="customer_group_id" value="{{ $group->id }}" @checked($selectedGroupId === (int) $group->id) required><x-customer-group-badge :group="$group" /></label>
                @endforeach
            </div>
            <p class="hint">Bestimmt die Verkaufspreise des Kunden.</p>
            @error('customer_group_id')<p class="er" role="alert">{{ $message }}</p>@enderror
        </div>
    </x-section>
</div>

<x-save-bar :cancel="$customer->exists && ! auth()->user()?->isCrm() ? route('customers.show', $customer) : route('customers.index')" :label="$customer->exists ? 'Änderungen speichern' : 'Kunde anlegen'" />
