@props(['title' => null, 'sub' => null, 'actions' => null])
<section {{ $attributes->class(['panel']) }}>
    @if ($title)
        <div class="ph"><div><h2 class="h">{{ $title }}</h2>@if ($sub)<span class="sub">{{ $sub }}</span>@endif</div>@if ($actions)<span class="r">{{ $actions }}</span>@endif</div>
    @endif
    {{ $slot }}
</section>
