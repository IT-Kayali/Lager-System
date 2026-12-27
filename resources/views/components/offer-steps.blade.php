@props(['offer'])
@php
    $steps = [\App\Models\Offer::STATUS_OFFER, \App\Models\Offer::STATUS_IN_PROGRESS, \App\Models\Offer::STATUS_READY, \App\Models\Offer::STATUS_COMPLETED];
    $position = array_search($offer->status, $steps, true);
@endphp
<section class="panel">
    <div class="ph"><h2 class="h">Status</h2><span class="r"><x-offer-status :status="$offer->status" /></span></div>
    @if ($position !== false)
        <ol class="steps">
            @foreach ($steps as $index => $step)
                <li @class(['d' => $index <= $position, 'n' => $index === $position]) @if ($index === $position) aria-current="step" @endif>{{ \App\Support\Ui::offerLabel($step) }}</li>
            @endforeach
        </ol>
    @endif
</section>
