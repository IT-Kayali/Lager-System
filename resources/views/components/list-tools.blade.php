{{-- Such- und Filterleiste jeder Liste. Suche und Filter laden die Liste ohne Neuladen der Seite (erp.js). --}}
@props([
    'action',
    'placeholder' => 'Suchen',
    'search' => '',
    'fields' => [],
    'field' => 'all',
    'exact' => null,
    'segments' => [],
    'segmentName' => 'status',
    'segment' => '',
    'active' => false,
    'searchName' => 'search',
])
@php
    $segmentQuery = collect(request()->query())->except(['page', 'reset', $segmentName])->reject(fn ($value) => $value === null || $value === '')->all();
@endphp
<form class="tools" method="GET" action="{{ $action }}" role="search" data-live-form>
    <div class="sf">
        <label class="srch"><i class="bi bi-search" aria-hidden="true"></i><input class="in" type="search" name="{{ $searchName }}" value="{{ $search }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" autocomplete="off" maxlength="255"></label>
        @if ($fields)
            <select class="in no-tomselect" name="search_field" aria-label="Suchen in">
                @foreach ($fields as $key => $label)
                    <option value="{{ $key === 'all' ? '' : $key }}" @selected($field === $key)>{{ $label }}</option>
                @endforeach
            </select>
        @endif
    </div>
    {{ $slot }}
    @if ($exact !== null)
        <label class="ex"><input type="checkbox" class="chk" name="exact" value="1" @checked($exact)>Exakter Wert</label>
    @endif
    @if ($segments)
        <input type="hidden" name="{{ $segmentName }}" value="{{ $segment }}" data-seg-field>
        <div class="lv" data-live>
            <div @class(['seg', 'farb' => collect($segments)->contains(fn ($item) => filled($item['tone'] ?? null))]) role="group" aria-label="Filter">
                @foreach ($segments as $item)
                    <a href="{{ $action }}?{{ http_build_query($segmentQuery + ($item['value'] === '' ? ['reset' => $segmentQuery === [] ? 1 : null] : [$segmentName => $item['value']])) }}" data-live-link @class(['fc '.($item['tone'] ?? '') => filled($item['tone'] ?? null)]) @if ((string) $segment === (string) $item['value']) aria-current="true" @endif>{{ $item['label'] }}@isset($item['count'])<i>{{ $item['count'] }}</i>@endisset</a>
                @endforeach
            </div>
        </div>
    @endif
    <div class="lv" data-live>
        @if ($active)
            <a class="btn plain zr" href="{{ $action }}?reset=1" data-live-link data-live-reset aria-label="Suche und Filter zurücksetzen" title="Suche und Filter zurücksetzen"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Zurücksetzen</span></a>
        @endif
    </div>
</form>
