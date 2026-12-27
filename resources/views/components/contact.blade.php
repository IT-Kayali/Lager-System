@props(['email' => null, 'phone' => null, 'countryCode' => '+49|DE', 'only' => null])
@if ($only !== 'phone')
    @if (filled($email))
        <a class="lk" href="mailto:{{ $email }}" title="E-Mail schreiben" aria-label="E-Mail an {{ $email }}"><i class="bi bi-envelope" aria-hidden="true"></i><span>{{ $email }}</span></a>
    @else
        <span class="kein">Keine E-Mail</span>
    @endif
@endif
@if ($only !== 'email')
    <x-whatsapp-link :number="$phone" :country-code="$countryCode ?: '+49|DE'" />
@endif
