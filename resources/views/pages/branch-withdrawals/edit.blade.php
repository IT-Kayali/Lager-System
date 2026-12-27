@php($routePrefix = auth()->user()?->isSales() ? 'sales.branch-withdrawals.' : 'branch-withdrawals.')

<x-layouts.premium title="Filialausgang bearbeiten" :subtitle="$withdrawal->withdrawal_number.', '.$withdrawal->branch_name" :back="route($routePrefix.'show', $withdrawal)" :back-label="$withdrawal->withdrawal_number">
    <form class="branch-editor-form" method="POST" action="{{ route($routePrefix.'update', $withdrawal) }}" data-dirty>
        @method('PUT')
        @include('pages.branch-withdrawals._form', ['submitLabel' => 'Änderungen speichern'])
    </form>
</x-layouts.premium>
