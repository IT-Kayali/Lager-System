{{-- Drei-Punkte-Menü; im Slot stehen Links, Knöpfe und Formulare --}}
@props(['label' => 'Aktionen', 'plain' => true])
<span class="mn"><button type="button" @class(['btn ic', 'plain' => $plain]) data-menu aria-label="{{ $label }}" aria-haspopup="true" aria-expanded="false"><i class="bi bi-three-dots" aria-hidden="true"></i></button><span class="menu">{{ $slot }}</span></span>
