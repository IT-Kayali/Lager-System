@props(['status'])
<x-status :tone="\App\Support\Ui::STOCK_TONES[$status] ?? 'mute'">{{ \App\Support\Ui::STOCK_LABELS[$status] ?? $status }}</x-status>
