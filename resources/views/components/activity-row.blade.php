{{-- Eine Zeile aus ActivityLogPresenter::present(); ein Klick zeigt alle gespeicherten Angaben. --}}
@props(['activity', 'user' => true])
<div class="row" data-pv="{{ json_encode($activity['preview'], JSON_UNESCAPED_UNICODE) }}" tabindex="0" role="button">
    <span class="g"><b>{{ $activity['action'] }}</b><small>{{ collect([$activity['subject'] !== '—' ? $activity['subject'] : null, $user ? $activity['user'] : null])->filter()->implode(', ') }}</small></span>
    <span class="right num v nowrap">{{ $activity['time'] }}</span>
</div>
