<x-section title="Knopffarben" sub="Speichern, Weiter und Abbrechen im ganzen System" id="button-appearance">
    <form id="button-appearance-form" class="pad stack" method="POST" action="{{ route('settings.button-appearance.update') }}" data-button-appearance-runtime>
        @csrf
        @method('PUT')
        <div class="fg">
            @foreach (['primary_button_background' => 'Hauptknopf, Hintergrund', 'primary_button_text' => 'Hauptknopf, Schrift', 'secondary_button_background' => 'Zweiter Knopf, Hintergrund', 'secondary_button_text' => 'Zweiter Knopf, Schrift'] as $field => $label)
                @php($color = old($field, $buttonTheme[$field]))
                <x-field :label="$label" :for="$field" :name="$field">
                    <div class="uni colr"><input id="{{ $field }}" name="{{ $field }}" type="color" value="{{ $color }}" required><span class="num">{{ $color }}</span></div>
                </x-field>
            @endforeach
        </div>
        <p class="hint">Der zweite Knopf passt sich mit den Standardfarben automatisch dem hellen und dunklen Design an.</p>
        <div class="fact">
            <button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>Farben speichern</button>
            <button class="btn" type="submit" name="reset_button_appearance" value="1" data-confirm="Standardfarben der Buttons wiederherstellen?"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Standard wiederherstellen</button>
        </div>
    </form>
</x-section>
