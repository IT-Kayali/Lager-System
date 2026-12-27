@props(['status'])
<x-status :tone="\App\Support\Ui::offerTone($status)">{{ \App\Support\Ui::offerLabel($status) }}</x-status>
