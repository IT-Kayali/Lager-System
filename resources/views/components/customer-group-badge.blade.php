@props(['group'])
@if ($group)
    <span {{ $attributes->class(['st', $group->colorClass()]) }}>{{ trim((string) $slot) !== '' ? $slot : $group->name }}</span>
@else
    <span class="st mute">Keine Gruppe</span>
@endif
