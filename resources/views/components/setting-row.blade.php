{{-- Eine einzelne Einstellung mit eigenem Speichern-Knopf. --}}
@props(['id' => null, 'action', 'label', 'hint', 'name', 'unit' => null])
<form method="POST" action="{{ $action }}" @if ($id) id="{{ $id }}" @endif class="row wr einst">
    @csrf
    @method('PUT')
    <span class="g"><label for="{{ $name }}">{{ $label }}</label><small>{{ $hint }}</small>@error($name)<span class="er" role="alert">{{ $message }}</span>@enderror</span>
    <span class="uni">{{ $slot }}@if ($unit)<em>{{ $unit }}</em>@endif<button class="btn" type="submit">Speichern</button></span>
</form>
