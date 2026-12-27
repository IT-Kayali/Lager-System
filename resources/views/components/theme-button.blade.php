@php($themeDark = (auth()->user()?->designTheme() ?? 'dark') === 'dark')
<button type="button" class="btn ic plain" data-theme-set="{{ $themeDark ? 'light' : 'dark' }}" aria-label="{{ $themeDark ? 'Helles' : 'Dunkles' }} Design einschalten" title="{{ $themeDark ? 'Helles' : 'Dunkles' }} Design"><i class="bi bi-{{ $themeDark ? 'sun' : 'moon' }}" aria-hidden="true"></i></button>
