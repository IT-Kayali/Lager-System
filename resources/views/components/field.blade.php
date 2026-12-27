@props(['label', 'for' => null, 'name' => null, 'full' => false, 'hint' => null, 'required' => false])
@php($fieldError = $name && isset($errors) ? $errors->first($name) : null)
<div {{ $attributes->class(['f', 'full' => $full]) }}>
    <label @if ($for) for="{{ $for }}" @endif>{{ $label }}@if ($required)<span class="rq" aria-hidden="true"> *</span>@endif</label>
    {{ $slot }}
    @if ($hint)<p class="hint">{{ $hint }}</p>@endif
    @if ($fieldError)<p class="er" role="alert">{{ $fieldError }}</p>@endif
</div>
