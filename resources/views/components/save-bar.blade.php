@props(['cancel', 'label' => 'Speichern', 'icon' => 'check-lg', 'danger' => false])
<div class="save"><a class="btn" href="{{ $cancel }}">Abbrechen</a>{{ $slot }}<button type="submit" @class(['btn', 'del' => $danger, 'pri' => ! $danger])><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }}</button></div>
