{{-- Adressfelder für Rechnung und Lieferung; $prefix ist „billing_“ oder „delivery_“. --}}
<div class="pad fg">
    <x-field label="Straße" :for="$prefix.'street'" :name="$prefix.'street'">
        <input id="{{ $prefix }}street" name="{{ $prefix }}street" class="in" value="{{ old($prefix.'street', $customer->{$prefix.'street'}) }}">
    </x-field>
    <x-field label="Hausnummer" :for="$prefix.'house_number'" :name="$prefix.'house_number'">
        <input id="{{ $prefix }}house_number" name="{{ $prefix }}house_number" class="in" value="{{ old($prefix.'house_number', $customer->{$prefix.'house_number'}) }}">
    </x-field>
    <x-field label="Adresszusatz" :for="$prefix.'address_addition'" :name="$prefix.'address_addition'" full>
        <input id="{{ $prefix }}address_addition" name="{{ $prefix }}address_addition" class="in" maxlength="255" placeholder="z. B. c/o Name, Apartment 12, Hinterhaus" value="{{ old($prefix.'address_addition', $customer->{$prefix.'address_addition'}) }}">
    </x-field>
    <x-field label="PLZ" :for="$prefix.'postal_code'" :name="$prefix.'postal_code'">
        <input id="{{ $prefix }}postal_code" name="{{ $prefix }}postal_code" class="in" value="{{ old($prefix.'postal_code', $customer->{$prefix.'postal_code'}) }}">
    </x-field>
    <x-field label="Stadt" :for="$prefix.'city'" :name="$prefix.'city'">
        <input id="{{ $prefix }}city" name="{{ $prefix }}city" class="in" value="{{ old($prefix.'city', $customer->{$prefix.'city'}) }}">
    </x-field>
    <x-field label="Land" :for="$prefix.'country'" :name="$prefix.'country'" full>
        <input id="{{ $prefix }}country" name="{{ $prefix }}country" class="in" value="{{ old($prefix.'country', $customer->{$prefix.'country'} ?: 'Deutschland') }}">
    </x-field>
</div>
