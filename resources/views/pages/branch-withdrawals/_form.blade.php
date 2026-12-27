@php
    use App\Models\BranchWithdrawal;

    $oldItems = old('items');
    $itemsForForm = $oldItems !== null ? collect($oldItems) : collect($formItems ?? []);

    if ($itemsForForm->isEmpty()) {
        $itemsForForm = collect([['product_id' => '', 'quantity' => '']]);
    }

    $isSales = (bool) auth()->user()?->isSales();
    $statusValue = old('status', $withdrawal->status ?: BranchWithdrawal::STATUS_OPEN);
    $branchValue = old('branch_name', $withdrawal->branch_name ?: BranchWithdrawal::BRANCH_MAIN);
    $unitLabels = ['gram' => 'g', 'liter' => 'L', 'piece' => 'Stk.'];
    $labels = BranchWithdrawal::statusLabels();
    $statusOptions = match (true) {
        $isSales => array_intersect_key($labels, array_flip([BranchWithdrawal::STATUS_OPEN, BranchWithdrawal::STATUS_IN_PROGRESS])),
        (bool) auth()->user()?->isWarehouse() => array_intersect_key($labels, array_flip([BranchWithdrawal::STATUS_IN_PROGRESS, BranchWithdrawal::STATUS_ISSUED])),
        default => $labels,
    };
    $stock = fn ($product) => (float) ($availableStock[$product->id] ?? $product->available_stock);
    $statusHelp = [
        BranchWithdrawal::STATUS_OPEN => 'Ware muss noch vorbereitet werden, kein Lagerabzug.',
        BranchWithdrawal::STATUS_IN_PROGRESS => 'Lager stellt die Ware zusammen, kein Lagerabzug.',
        BranchWithdrawal::STATUS_ISSUED => 'Mengen werden sofort per FIFO abgezogen.',
        BranchWithdrawal::STATUS_CANCELLED => 'Ausgegebene Mengen werden zurückgebucht.',
    ];
@endphp

@csrf

<div class="g2">
    <div class="stack">
        <x-section title="Filiale und Status">
            <div class="pad fg">
                <x-field label="Filiale" for="branch_name" name="branch_name" required>
                    <select id="branch_name" name="branch_name" class="in no-tomselect" data-sort="false" required>
                        @foreach (BranchWithdrawal::branches() as $value => $label)
                            <option value="{{ $value }}" @selected($branchValue === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Status" for="status" name="status" required>
                    <select id="status" name="status" class="in no-tomselect" data-sort="false" required>
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($statusValue === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Notiz (optional)" for="note" name="note" full>
                    <textarea id="note" name="note" rows="3" class="in" placeholder="Hinweis für den Lagermitarbeiter">{{ old('note', $withdrawal->note) }}</textarea>
                </x-field>
            </div>
        </x-section>

        <x-section title="Produktpositionen">
            <div class="pad">
                <div class="pos zwei ph0" aria-hidden="true"><span>Produkt</span><span>Menge</span></div>
                <div id="branch-withdrawal-items" data-stock-limits="{{ json_encode($products->mapWithKeys(fn ($product) => [(string) $product->id => ['max' => $stock($product), 'unit' => $unitLabels[$product->unit] ?? $product->unit]])) }}">
                    @foreach ($itemsForForm as $index => $item)
                        <div class="pos zwei" data-item-row role="group" aria-label="Position {{ $loop->iteration }}">
                            <div class="f">
                                <select name="items[{{ $index }}][product_id]" class="in" data-search="true" aria-label="Produkt Position {{ $loop->iteration }}">
                                    <option value="">Produkt auswählen</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}" @selected((string) ($item['product_id'] ?? '') === (string) $product->id)>{{ $product->name }}@if ($product->product_code) — {{ $product->product_code }}@endif | {{ number_format($stock($product), 2, ',', '.') }} {{ $unitLabels[$product->unit] ?? $product->unit }} verfügbar</option>
                                    @endforeach
                                </select>
                                <p class="hint num" data-stock-hint aria-live="polite"></p>
                                @foreach (['product_id', 'quantity'] as $itemField)
                                    @error("items.$index.$itemField")<p class="er" role="alert">{{ $message }}</p>@enderror
                                @endforeach
                            </div>
                            <div class="f"><input name="items[{{ $index }}][quantity]" type="number" step="0.001" min="0.001" max="999999999" class="in num right" value="{{ $item['quantity'] ?? '' }}" placeholder="Menge" aria-label="Menge Position {{ $loop->iteration }}"></div>
                            <button type="button" class="btn ic plain bad remove-branch-item" title="Position entfernen" aria-label="Position entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        </div>
                    @endforeach
                </div>
                @error('items')<p class="er" role="alert">{{ $message }}</p>@enderror
                <p class="hint">Die nächste Zeile erscheint automatisch. Mit Enter im Mengenfeld geht es direkt zum nächsten Produkt.</p>
            </div>
        </x-section>
    </div>

    <x-section title="Status steuert den Bestand">
        @foreach (array_intersect_key($statusHelp, $statusOptions) as $statusKey => $text)
            <div class="row"><span class="g"><x-branch-status :status="$statusKey" /><small>{{ $text }}</small></span></div>
        @endforeach
    </x-section>
</div>

<x-save-bar :cancel="$withdrawal->exists ? route($isSales ? 'sales.branch-withdrawals.show' : 'branch-withdrawals.show', $withdrawal) : route($isSales ? 'sales.branch-withdrawals.index' : 'branch-withdrawals.index')" :label="$submitLabel" />

<template id="branch-item-template">
    <div class="pos zwei" data-item-row role="group" aria-label="Position">
        <div class="f">
            <select data-name="product_id" class="in" data-search="true" aria-label="Produkt">
                <option value="">Produkt auswählen</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}@if ($product->product_code) — {{ $product->product_code }}@endif | {{ number_format($stock($product), 2, ',', '.') }} {{ $unitLabels[$product->unit] ?? $product->unit }} verfügbar</option>
                @endforeach
            </select>
            <p class="hint num" data-stock-hint aria-live="polite"></p>
        </div>
        <div class="f"><input data-name="quantity" type="number" step="0.001" min="0.001" max="999999999" class="in num right" placeholder="Menge" aria-label="Menge"></div>
        <button type="button" class="btn ic plain bad remove-branch-item" title="Position entfernen" aria-label="Position entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
    </div>
</template>

<script src="{{ \App\Support\AssetVersion::url(asset('js/branch-withdrawal-runtime.js')) }}" defer></script>
