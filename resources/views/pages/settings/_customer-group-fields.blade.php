{{-- Felder einer Kundengruppe; $key macht die IDs eindeutig, $bag ist die Fehlerliste. --}}
@php($groupErrors = $errors->getBag($bag))
<div class="fg">
    <div class="f full">
        <label for="group_name_{{ $key }}">Name<span class="rq" aria-hidden="true"> *</span></label>
        <input id="group_name_{{ $key }}" name="name" class="in" maxlength="100" value="{{ $values['name'] }}" data-group-name autocomplete="off" required>
        @if ($groupErrors->has('name'))<p class="er" role="alert">{{ $groupErrors->first('name') }}</p>@endif
    </div>
    <div class="f">
        <label for="group_color_{{ $key }}">Farbe<span class="rq" aria-hidden="true"> *</span></label>
        <div class="uni colr"><input id="group_color_{{ $key }}" name="color" type="color" value="{{ $values['color'] }}" data-background-color required><span class="num">{{ $values['color'] }}</span></div>
        @if ($groupErrors->has('color'))<p class="er" role="alert">{{ $groupErrors->first('color') }}</p>@endif
    </div>
    {{-- Die Schriftfarbe berechnet das Design für Hell und Dunkel selbst; der gespeicherte Wert bleibt erhalten. --}}
    <input type="hidden" name="text_color_auto" value="{{ $values['auto'] ? 1 : 0 }}">
    <input type="hidden" name="text_color" value="{{ $values['text_color'] }}">
    <div class="f full">
        <label for="group_description_{{ $key }}">Beschreibung (optional)</label>
        <textarea id="group_description_{{ $key }}" name="description" class="in" rows="2" maxlength="1000">{{ $values['description'] }}</textarea>
        @if ($groupErrors->has('description'))<p class="er" role="alert">{{ $groupErrors->first('description') }}</p>@endif
    </div>
</div>
