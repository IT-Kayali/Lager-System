<x-layouts.premium title="Charge bearbeiten" :subtitle="collect([$batch->product?->name, $batch->batch_number])->filter()->implode(', ')" :back="route('batches.show', $batch)" :back-label="$batch->batch_number">
    <form method="POST" action="{{ route('batches.update', $batch) }}" data-dirty>
        @method('PUT')
        @include('pages.batches._form')
    </form>
</x-layouts.premium>
