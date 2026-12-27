<x-layouts.premium title="Menge abbuchen" subtitle="Die ältesten Chargen werden zuerst abgezogen (FIFO)" :back="route('batches.index')" back-label="Chargen & FIFO">
    <form class="frm" method="POST" action="{{ route('batches.fifo-out.store') }}" data-dirty>
        @csrf
        <div class="one">
            <x-section title="Abbuchung">
                <div class="pad fg">
                    <x-field label="Produkt" for="product_id" name="product_id" full required>
                        <select id="product_id" name="product_id" class="in" required>
                            <option value="">Produkt auswählen</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>{{ $product->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Menge" for="quantity" name="quantity" required>
                        <input id="quantity" name="quantity" type="number" step="0.01" min="0.01" class="in num" value="{{ old('quantity') }}" placeholder="z. B. 50" required>
                    </x-field>
                    <x-field label="Notiz (optional)" for="note" name="note" full>
                        <textarea id="note" name="note" rows="3" class="in">{{ old('note') }}</textarea>
                    </x-field>
                </div>
            </x-section>
        </div>
        <x-save-bar :cancel="route('batches.index')" label="Abbuchen" />
    </form>
</x-layouts.premium>
