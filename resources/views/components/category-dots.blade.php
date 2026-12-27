@props(['categories'])
@forelse ($categories as $category)
    <span class="kt1"><span class="dot kat-{{ $category->id }}"></span>{{ $category->name }}</span>
@empty
    <span class="kein">Ohne Kategorie</span>
@endforelse
