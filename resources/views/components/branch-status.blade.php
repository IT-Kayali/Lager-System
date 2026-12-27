@props(['status'])
<x-status :tone="\App\Support\Ui::branchTone($status)">{{ \App\Support\Ui::branchLabel($status) }}</x-status>
