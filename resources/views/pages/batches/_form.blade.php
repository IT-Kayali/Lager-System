@php
    $receivedValue = old('received_at', ! empty($batch->received_at) ? \Illuminate\Support\Carbon::parse($batch->received_at)->format('Y-m-d') : now()->format('Y-m-d'));
    $expiryMonths = $defaultBatchExpiryMonths ?? 24;
    $expiresValue = old('expires_at', match (true) {
        ! empty($batch->expires_at) => \Illuminate\Support\Carbon::parse($batch->expires_at)->format('Y-m-d'),
        (bool) $batch->exists => '',
        default => \Illuminate\Support\Carbon::parse($receivedValue)->addMonthsNoOverflow($expiryMonths)->format('Y-m-d'),
    });
@endphp

@csrf

<div class="g2">
    <div class="stack">
        <x-section title="Chargendaten">
            <div class="pad fg">
                <x-field label="Produkt" for="product_id" name="product_id" full required>
                    <select id="product_id" name="product_id" class="in" required>
                        <option value="">Produkt auswählen</option>
                        @foreach (($products ?? collect()) as $product)
                            <option value="{{ $product->id }}" @selected((string) old('product_id', $batch->product_id ?? '') === (string) $product->id)>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Menge" for="quantity" name="quantity" required>
                    <input id="quantity" name="quantity" type="number" step="0.01" min="0" class="in num" value="{{ old('quantity', $batch->quantity ?? '') }}" placeholder="z. B. 1000" required>
                </x-field>
                <x-field label="Batchnummer" for="batch_number" name="batch_number">
                    <input id="batch_number" name="batch_number" class="in" value="{{ old('batch_number', $batch->batch_number ?? '') }}" placeholder="automatisch" autocomplete="off">
                </x-field>
            </div>
        </x-section>

        <x-section title="Datum">
            <div class="pad fg">
                <x-field label="Wareneingangsdatum" for="received_at" name="received_at" required>
                    <input id="received_at" name="received_at" type="date" class="in" value="{{ $receivedValue }}" required>
                </x-field>
                <x-field label="Ablaufdatum" for="expires_at" name="expires_at" :hint="$batch->exists ? 'Nur zur Information, sperrt den Verkauf nicht.' : 'Vorschlag: '.$expiryMonths.' Monate nach Wareneingang, änderbar. Sperrt den Verkauf nicht.'">
                    <input id="expires_at" name="expires_at" type="date" class="in" value="{{ $expiresValue }}" data-batch-expiry-runtime data-default-months="{{ $expiryMonths }}" data-auto-expiry="{{ $batch->exists ? '0' : '1' }}">
                </x-field>
            </div>
        </x-section>
    </div>

    <x-section title="So wird ausgebucht">
        <div class="row"><span class="g"><b>Älteste Charge zuerst</b><small>Bei Verkauf und Filialausgang wird immer der älteste Wareneingang zuerst abgezogen (FIFO).</small></span></div>
        <div class="row"><span class="g"><b>Batchnummer</b><small>Ohne Eingabe vergibt das System eine Nummer mit OW.</small></span></div>
        @if ($batch->exists)
            <div class="row"><span class="g"><b>Menge ändern</b><small>Jede Änderung wird als Lagerbewegung gespeichert.</small></span></div>
        @endif
    </x-section>
</div>

<x-save-bar :cancel="$batch->exists ? route('batches.show', $batch) : route('batches.index')" :label="$batch->exists ? 'Änderungen speichern' : 'Charge anlegen'" />
