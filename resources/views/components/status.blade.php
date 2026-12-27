@props(['tone' => 'mute'])
<span {{ $attributes->class(['st', $tone]) }}>{{ $slot }}</span>
