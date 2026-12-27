{{-- Bestätigung mit Passwort und festem Text; $prefix für IDs, $phrase, $understood --}}
<x-section title="Bestätigen">
    <div class="pad fg">
        <x-field label="Aktuelles Admin-Passwort" :for="$prefix.'_password'" name="current_password" required>
            <input id="{{ $prefix }}_password" name="current_password" type="password" class="in" autocomplete="current-password" required>
        </x-field>
        <x-field label="Bestätigungstext" :for="$prefix.'_confirmation'" name="confirmation" :hint="'Bitte '.$phrase.' eingeben.'" required>
            <input id="{{ $prefix }}_confirmation" name="confirmation" type="text" class="in" placeholder="{{ $phrase }}" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" required>
        </x-field>
        <div class="f full">
            <label class="cc"><input class="chk" type="checkbox" name="acknowledge" value="1" required><span>{{ $understood }}</span></label>
            @error('acknowledge')<p class="er" role="alert">{{ $message }}</p>@enderror
        </div>
    </div>
</x-section>
