{{-- Auswahlfelder der Statistik: [name, Beschriftung, "Alle"-Text, Optionen, mit Suche] --}}
@foreach ($selects as [$field, $label, $all, $options, $searchable])
    <div class="f">
        <label for="statistics-{{ $field }}">{{ $label }}</label>
        <select id="statistics-{{ $field }}" name="{{ $field }}" @class(['in', 'no-tomselect' => ! $searchable])>
            <option value="">{{ $all }}</option>
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
    </div>
@endforeach
