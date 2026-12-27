@php($created = \Carbon\Carbon::parse($backup['created_at'])->format('d.m.Y, H:i'))
<div class="row bkr">
    <span class="g"><b class="num">{{ $created }}</b><small>{{ $type }}, {{ $backup['size_formatted'] }}</small><small class="ellipse" title="Prüfsumme {{ $backup['sha256'] }}">{{ $backup['filename'] }}</small></span>
    <a class="btn ic" href="{{ route('settings.backups.download', ['filename' => $backup['filename']]) }}" title="Herunterladen" aria-label="Sicherung vom {{ $created }} herunterladen"><i class="bi bi-download" aria-hidden="true"></i></a>
    <a class="btn" href="{{ route('settings.backups.restore.confirm', ['filename' => $backup['filename']]) }}" @if ($safety) title="Sicherheitskopie zurückspielen" @endif><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>{{ $safety ? 'Zurückspielen' : 'Wiederherstellen' }}</a>
    <form method="POST" action="{{ route('settings.backups.destroy', ['filename' => $backup['filename']]) }}" data-confirm="Sicherung vom {{ $created }} wirklich dauerhaft löschen?">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn ic plain bad" title="Löschen" aria-label="Sicherung vom {{ $created }} löschen"><i class="bi bi-trash" aria-hidden="true"></i></button>
    </form>
</div>
