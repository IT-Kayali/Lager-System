@php
    use App\Http\Controllers\DashboardController;
    use App\Support\Ui;

    $rankingPrefix = $rankingLimit === null ? 'Alle Artikel –' : 'Top '.$rankingLimit;
    $presets = [10, 25, 50, 100];
@endphp

<x-layouts.premium title="Dashboard">
    <x-slot name="actions">
        <a class="btn pri" href="{{ route('offers.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Neues Angebot</a>
    </x-slot>

    <x-kpis :items="[
        ['label' => 'Produkte', 'value' => $stats['products'], 'tone' => 'products', 'icon' => 'box-seam', 'url' => route('products.index')],
        ['label' => 'Aktive Reservierungen', 'value' => $stats['reservations'], 'tone' => 'stats', 'icon' => 'layers', 'url' => route('offers.index', ['status' => 'reserved'])],
        ['label' => 'Angebote gesamt', 'value' => $stats['offers'], 'tone' => 'offers', 'icon' => 'receipt', 'url' => route('offers.index')],
        ['label' => 'Kritische Bestände', 'value' => $stats['critical'], 'tone' => 'warnings', 'icon' => 'exclamation-triangle', 'url' => route('warnings.index', ['filter' => 'critical'])],
    ]" />

    <div class="g2">
        <x-section title="Verkaufsrangliste" :sub="'Erledigte Verkäufe nach Menge, '.$topSellingProducts->count().' von '.$rankingTotal.' Artikeln je Liste'">
            <x-slot:actions>
                <span class="rkf">
                    <span class="seg" role="group" aria-label="Anzahl der Artikel">
                        @foreach ($presets as $preset)
                            <a href="{{ route('dashboard', ['anzahl' => $preset]) }}" @if ($rankingLimit === $preset) aria-current="true" @endif>{{ $preset }}</a>
                        @endforeach
                        <a href="{{ route('dashboard', ['anzahl' => 'alle']) }}" @if ($rankingLimit === null) aria-current="true" @endif>Alle</a>
                    </span>
                    <form method="GET" action="{{ route('dashboard') }}">
                        <input class="in num" id="rkn" name="anzahl" type="number" min="1" max="{{ DashboardController::RANKING_MAX }}" step="1" inputmode="numeric" autocomplete="off" value="{{ $rankingLimit !== null && ! in_array($rankingLimit, $presets, true) ? $rankingLimit : '' }}" placeholder="Eigene" aria-label="Eigene Anzahl" title="Eigene Anzahl, mit Enter übernehmen" data-auto-submit required>
                    </form>
                </span>
            </x-slot:actions>
            <div class="half">
                @foreach ([[$rankingPrefix.' meistverkauft', $topSellingProducts], [$rankingPrefix.' am wenigsten verkauft', $leastSellingProducts]] as [$heading, $ranking])
                    <div>
                        <h3>{{ $heading }}</h3>
                        @forelse ($ranking as $product)
                            <a class="row" href="{{ route('products.show', $product->name) }}"><span class="rk num">{{ $loop->iteration }}</span><span class="g trunc">{{ $product->name }}</span><span class="num nowrap"><strong>{{ Ui::quantity($product->sold_quantity) }}</strong> {{ Ui::unit($product->unit) }}</span></a>
                        @empty
                            <div class="empty">Noch keine Produkte vorhanden.</div>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </x-section>

        <div class="stack">
            <x-section title="Lagerstatus">
                @foreach ([['bad', 'Kritisch', $stats['critical'], route('warnings.index', ['filter' => 'critical'])], ['warn', 'Niedrig', $stats['low'], route('warnings.index', ['filter' => 'low'])], ['ok', 'Ausreichend', $stats['products'] - $stats['critical'] - $stats['low'], route('products.index', ['status' => 'ok'])]] as [$tone, $label, $count, $url])
                    <a class="row" href="{{ $url }}"><span class="g"><x-status :tone="$tone">{{ $label }}</x-status></span><b class="num">{{ $count }}</b><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                @endforeach
            </x-section>

            <x-section title="Letzte Aktivitäten">
                <x-slot:actions><button type="button" class="btn" data-dialog-open="activityModal">Alle anzeigen</button></x-slot:actions>
                @forelse ($latestActivities->take(4) as $activity)
                    <x-activity-row :activity="$activity" />
                @empty
                    <div class="empty">Noch keine Aktivitäten vorhanden.</div>
                @endforelse
            </x-section>
        </div>
    </div>

    <dialog id="activityModal" class="weit" aria-labelledby="activityModalTitle">
        <h2 id="activityModalTitle">Letzte Aktivitäten</h2>
        <div class="lgl">
            @forelse ($latestActivities as $activity)
                <div class="row"><span class="g"><b>{{ $activity['action'] }}</b><small>{{ collect([$activity['subject'] !== '—' ? $activity['subject'] : null, $activity['user']])->filter()->implode(', ') }}</small></span><span class="right num v">{{ $activity['date'] }}</span></div>
            @empty
                <div class="empty">Noch keine Aktivitäten vorhanden.</div>
            @endforelse
        </div>
        <div class="a"><button type="button" class="btn pri" data-dialog-close="activityModal">Schließen</button></div>
    </dialog>
</x-layouts.premium>
