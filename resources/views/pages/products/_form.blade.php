@php
    $productCategories = \App\Models\ProductCategory::query()->where('is_active', true)->orderBy('name')->get();
    $selectedCategoryIds = collect(old(
        'category_ids',
        $product->exists ? $product->categories()->pluck('product_categories.id')->all() : []
    ))->map(fn ($id) => (string) $id)->all();
    $noSuppliers = ($suppliers ?? collect())->isEmpty();
@endphp

@csrf

<div class="g2">
    <div class="stack">
        <x-section title="Stammdaten">
            <div class="pad fg">
                <x-field label="Bezeichnung" for="name" name="name" full required>
                    <input id="name" name="name" class="in" value="{{ old('name', $product->name) }}" autocomplete="off" required>
                </x-field>
                <x-field label="Fake Name" for="manufacturer_designation" name="manufacturer_designation">
                    <input id="manufacturer_designation" name="manufacturer_designation" class="in" value="{{ old('manufacturer_designation', $product->manufacturer_designation) }}" autocomplete="off">
                </x-field>
                <x-field label="Code-Nummer" for="serial_number" name="serial_number">
                    <input id="serial_number" name="serial_number" class="in" value="{{ old('serial_number', $product->serial_number) }}" autocomplete="off">
                </x-field>
                <x-field label="Einheit" for="unit" name="unit" required>
                    <select id="unit" name="unit" class="in no-tomselect" required>
                        @foreach (['gram' => 'Gramm', 'liter' => 'Liter', 'piece' => 'Stück'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('unit', $product->unit) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Lieferant" for="supplier_id" name="supplier_id">
                    <select id="supplier_id" name="supplier_id" class="in">
                        <option value="">Kein Lieferant ausgewählt</option>
                        @foreach (($suppliers ?? collect()) as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $product->supplier_id) === (string) $supplier->id)>{{ $supplier->company_name }}</option>
                        @endforeach
                    </select>
                    @if ($noSuppliers)<p class="hint">Noch kein Lieferant vorhanden. <a class="ul" href="{{ route('suppliers.create') }}">Lieferant anlegen</a></p>@endif
                </x-field>
            </div>
        </x-section>

        <x-section title="Kategorien" sub="Mehrere sind möglich">
            <div class="pad">
                @if ($productCategories->isNotEmpty())
                    <div class="ccs">
                        @foreach ($productCategories as $category)
                            <label class="cc"><input class="chk" type="checkbox" name="category_ids[]" value="{{ $category->id }}" @checked(in_array((string) $category->id, $selectedCategoryIds, true))><span class="dot kat-{{ $category->id }}"></span><span>{{ $category->name }}</span></label>
                        @endforeach
                    </div>
                @else
                    <p class="hint">Noch keine Kategorien vorhanden. <a class="ul" href="{{ route('product-categories.create') }}">Kategorie anlegen</a></p>
                @endif
                @error('category_ids')<p class="er" role="alert">{{ $message }}</p>@enderror
                @error('category_ids.*')<p class="er" role="alert">{{ $message }}</p>@enderror
            </div>
        </x-section>

        @if (! $product->exists)
            @php
                $initialBatchRows = collect(old('initial_batches', [
                    ['quantity' => '', 'batch_number' => '', 'received_at' => now()->format('Y-m-d'), 'expires_at' => ''],
                ]))->values();
            @endphp
            <x-section title="Erster Bestand" sub="Optional, legt gleich eine Charge an">
                <div class="pad">
                    <div id="initial-batches-wrapper" data-default-received="{{ now()->format('Y-m-d') }}">
                        @foreach ($initialBatchRows as $index => $row)
                            <div class="rw vier initial-batch-row">
                                <label class="f"><span class="lb">Menge</span><input name="initial_batches[{{ $index }}][quantity]" data-name="quantity" type="number" step="0.01" min="0" class="in num initial-batch-trigger" value="{{ $row['quantity'] ?? '' }}" placeholder="z. B. 1000"></label>
                                <label class="f"><span class="lb">Batchnummer</span><input name="initial_batches[{{ $index }}][batch_number]" data-name="batch_number" class="in initial-batch-trigger" value="{{ $row['batch_number'] ?? '' }}" placeholder="automatisch" autocomplete="off"></label>
                                <label class="f"><span class="lb">Wareneingang</span><input name="initial_batches[{{ $index }}][received_at]" data-name="received_at" type="date" class="in" value="{{ $row['received_at'] ?? now()->format('Y-m-d') }}"></label>
                                <label class="f"><span class="lb">Ablaufdatum</span><input name="initial_batches[{{ $index }}][expires_at]" data-name="expires_at" type="date" class="in initial-batch-trigger" value="{{ $row['expires_at'] ?? '' }}"></label>
                                <button type="button" class="btn ic plain bad initial-batch-remove" title="Charge entfernen" aria-label="Charge entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                @foreach (['quantity', 'batch_number', 'received_at', 'expires_at'] as $batchField)
                                    @error("initial_batches.$index.$batchField")<p class="er" role="alert">{{ $message }}</p>@enderror
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    @error('initial_batches')<p class="er" role="alert">{{ $message }}</p>@enderror
                    <p class="hint">Die nächste Zeile erscheint automatisch, sobald du diese ausfüllst.</p>
                    <template id="initial-batch-template">
                        <div class="rw vier initial-batch-row">
                            <label class="f"><span class="lb">Menge</span><input data-name="quantity" type="number" step="0.01" min="0" class="in num initial-batch-trigger" placeholder="z. B. 1000"></label>
                            <label class="f"><span class="lb">Batchnummer</span><input data-name="batch_number" class="in initial-batch-trigger" placeholder="automatisch" autocomplete="off"></label>
                            <label class="f"><span class="lb">Wareneingang</span><input data-name="received_at" type="date" class="in"></label>
                            <label class="f"><span class="lb">Ablaufdatum</span><input data-name="expires_at" type="date" class="in initial-batch-trigger"></label>
                            <button type="button" class="btn ic plain bad initial-batch-remove" title="Charge entfernen" aria-label="Charge entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        </div>
                    </template>
                </div>
            </x-section>
            <script src="{{ \App\Support\AssetVersion::url(asset('js/product-initial-batches-runtime.js')) }}" defer></script>
        @endif

        <x-section title="Beschreibung">
            <div class="pad">
                <x-field label="Beschreibung (optional)" for="description" name="description">
                    <textarea id="description" name="description" rows="4" class="in">{{ old('description', $product->description) }}</textarea>
                </x-field>
            </div>
        </x-section>
    </div>

    <div class="stack">
        <x-section title="Mindestbestand">
            <div class="pad">
                <x-field label="Mindestbestand" for="minimum_stock" name="minimum_stock" hint="Darunter erscheint das Produkt unter Warnungen." required>
                    <input id="minimum_stock" name="minimum_stock" type="number" step="0.01" min="0" class="in num" value="{{ old('minimum_stock', $product->minimum_stock === null ? null : (float) $product->minimum_stock) }}" required>
                </x-field>
            </div>
        </x-section>
        @if ($product->exists)
            <x-section title="Aktueller Bestand">
                <x-slot:actions><x-stock-status :status="$product->stock_status" /></x-slot:actions>
                <div class="pad"><x-stock-bar :product="$product" /></div>
                <x-stock-key />
            </x-section>
        @endif
    </div>
</div>

<x-save-bar :cancel="$product->exists ? route('products.show', $product) : route('products.index')" :label="$product->exists ? 'Änderungen speichern' : 'Produkt anlegen'" />
