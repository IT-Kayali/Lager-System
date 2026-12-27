@props(['label'])
<div {{ $attributes->class(['row']) }}><span class="g v">{{ $label }}</span><span class="right pw">{{ $slot->isEmpty() ? '—' : $slot }}</span></div>
