{{-- Kacheln: label, value, tone (Farbklasse t-…), icon, optional url und note --}}
@props(['items'])
<div {{ $attributes->class(['kpi']) }}>
    @foreach ($items as $item)
        <{{ isset($item['url']) ? 'a' : 'div' }} class="t-{{ $item['tone'] }}" @isset($item['url']) href="{{ $item['url'] }}" @endisset>
            <span class="ti t-{{ $item['tone'] }}"><i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i></span>
            <span>{{ $item['label'] }}</span>
            <b class="num">{{ $item['value'] }}</b>
            @isset($item['note'])<em>{{ $item['note'] }}</em>@endisset
        </{{ isset($item['url']) ? 'a' : 'div' }}>
    @endforeach
</div>
