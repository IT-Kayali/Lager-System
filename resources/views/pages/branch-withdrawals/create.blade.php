@php
    $isSales = auth()->user()?->isSales();
    $routePrefix = $isSales ? 'sales.branch-withdrawals.' : 'branch-withdrawals.';
@endphp

<x-layouts.premium title="Neuer Filialausgang" :back="route($routePrefix.'index')" back-label="Filialausgang">
    <form
        class="branch-editor-form"
        method="POST"
        action="{{ route($routePrefix.'store') }}"
        data-dirty
        @if ($isSales)
            data-sales-branch-create
            data-open-status="{{ \App\Models\BranchWithdrawal::STATUS_OPEN }}"
            data-default-index-url="{{ route('branch-withdrawals.index') }}"
            data-sales-index-url="{{ route('sales.branch-withdrawals.index') }}"
        @endif
    >
        @if ($isSales)
            <input type="hidden" name="status" value="{{ \App\Models\BranchWithdrawal::STATUS_OPEN }}">
        @endif

        @include('pages.branch-withdrawals._form', ['submitLabel' => 'Filialausgang anlegen'])
    </form>
</x-layouts.premium>
