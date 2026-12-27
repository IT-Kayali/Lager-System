@php($categoryColor = old('color', $category->color ?: '#d4af37'))

@csrf

<div class="g2">
    <x-section title="Basisdaten">
        <div class="pad fg">
            <x-field label="Kategoriename" for="name" name="name" required>
                <input id="name" name="name" class="in" value="{{ old('name', $category->name) }}" autocomplete="off" required>
            </x-field>
            <x-field label="Priorität" for="priority" name="priority" hint="1 = zuerst auf Angebot, Rechnung und Lieferscheinen. Andere Kategorien rücken automatisch nach." required>
                <input id="priority" name="priority" type="number" min="1" step="1" inputmode="numeric" class="in num" value="{{ old('priority', $category->priority) }}" required>
            </x-field>
            <x-field label="Slug (optional)" for="slug" name="slug" full>
                <input id="slug" name="slug" class="in" value="{{ old('slug', $category->slug) }}" placeholder="wird automatisch erzeugt" autocomplete="off">
            </x-field>
            <x-field label="Beschreibung (optional)" for="description" name="description" full>
                <textarea id="description" name="description" rows="4" class="in">{{ old('description', $category->description) }}</textarea>
            </x-field>
        </div>
    </x-section>

    <x-section title="Darstellung und Preise">
        <div class="pad">
            <x-field label="Farbe" for="color" name="color">
                <div class="uni colr"><input id="color" name="color" type="color" value="{{ $categoryColor }}"><span class="num">{{ $categoryColor }}</span></div>
            </x-field>
        </div>
        <label class="row tg"><span class="g">Aktiv<small>In Listen und Formularen auswählbar</small></span><input type="hidden" name="is_active" value="0"><input type="checkbox" class="sw" name="is_active" value="1" @checked(old('is_active', $category->is_active))></label>
        <label class="row tg"><span class="g">Preisstaffeln verwenden<small>Aus: freie Mengenregeln je Produkt und Kundengruppe</small></span><input type="hidden" name="price_tiers_enabled" value="0"><input type="checkbox" class="sw" name="price_tiers_enabled" value="1" @checked(old('price_tiers_enabled', $category->price_tiers_enabled ?? true))></label>
        @error('price_tiers_enabled')<p class="er pad" role="alert">{{ $message }}</p>@enderror
    </x-section>
</div>

<x-save-bar :cancel="$category->exists ? route('product-categories.show', $category) : route('product-categories.index')" :label="$submitLabel" />
