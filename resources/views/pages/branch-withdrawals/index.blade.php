@php
    use App\Models\BranchWithdrawal;
    use App\Support\Ui;

    $isManager = (bool) auth()->user()?->isManager();
    $isSales = (bool) auth()->user()?->isSales();
    $isWarehouse = (bool) auth()->user()?->isWarehouse();
    $routePrefix = $isSales ? 'sales.branch-withdrawals.' : 'branch-withdrawals.';
    $indexUrl = route($routePrefix.'index');
    $filterActive = $search !== '' || $searchField !== 'all' || $exact || $selectedStatus !== '' || $selectedBranch !== '' || $period !== '';

    $visibleStatuses = array_keys(BranchWithdrawal::statusLabels());
    if ($isWarehouse) {
        $visibleStatuses = array_values(array_diff($visibleStatuses, [BranchWithdrawal::STATUS_OPEN]));
    }
    $segments = [['value' => '', 'label' => 'Alle', 'count' => $statusCounts->sum()]];
    foreach ($visibleStatuses as $statusKey) {
        $segments[] = ['value' => $statusKey, 'label' => Ui::branchLabel($statusKey), 'count' => $statusCounts[$statusKey] ?? 0, 'tone' => Ui::branchTone($statusKey)];
    }
@endphp

<x-layouts.premium title="Filialausgang">
    <x-slot:actions>
        <a class="btn pri" href="{{ route($routePrefix.'create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Filialausgang</a>
    </x-slot:actions>

    <x-list-tools
        :action="$indexUrl"
        placeholder="Nummer, Produkt, Mitarbeiter, Notiz"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'number' => 'Filialausgang', 'product' => 'Produkt', 'employee' => 'Mitarbeiter', 'note' => 'Notiz']"
        :field="$searchField"
        :exact="$exact"
        :segment="$selectedStatus"
        :segments="$segments"
        :active="$filterActive"
    >
        <x-filter-select name="branch" all="Alle Filialen" :options="BranchWithdrawal::branches()" :value="$selectedBranch" />
        <x-filter-select name="period" all="Alle Zeiten" :options="\App\Support\ListFilters::PERIODS" :value="$period" />
    </x-list-tools>

    <div class="panel" data-live>
        @if ($withdrawals->isNotEmpty())
            <table class="list">
                <thead><tr><th>Auftrag</th><th class="md">Datum</th><th>Status</th><th class="lg">Mitarbeiter</th><th class="lg">Notiz</th>@unless ($isSales)<th class="dc">Dokumente</th>@endunless<th><span class="vh">Aktionen</span></th></tr></thead>
                <tbody>
                    @foreach ($withdrawals as $withdrawal)
                        @php
                            $showUrl = route($routePrefix.'show', $withdrawal);
                            $canEdit = $isManager || ($isSales && $withdrawal->status === BranchWithdrawal::STATUS_OPEN);
                        @endphp
                        <tr>
                            <td class="m"><a class="rl" href="{{ $showUrl }}" data-row-link="Filialausgang {{ $withdrawal->withdrawal_number }} öffnen"><b>{{ $withdrawal->branch_name }}</b></a><small class="num">{{ $withdrawal->withdrawal_number }}</small></td>
                            <td class="md num" title="{{ $withdrawal->created_at?->format('d.m.Y H:i') }}">{{ $withdrawal->created_at?->format('d.m.Y') }}</td>
                            <td><x-branch-status :status="$withdrawal->status" /></td>
                            <td class="lg">{{ $withdrawal->user?->name ?? 'System' }}</td>
                            <td class="lg" title="{{ $withdrawal->note }}">{{ filled($withdrawal->note) ? Str::limit($withdrawal->note, 60) : '—' }}</td>
                            @unless ($isSales)
                                <td class="dc"><span><a class="btn ic plain" href="{{ route('branch-withdrawals.delivery-note', $withdrawal) }}" target="_blank" rel="noopener" title="Filial-Lieferschein öffnen" aria-label="Filial-Lieferschein zu {{ $withdrawal->withdrawal_number }} öffnen"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i></a></span></td>
                            @endunless
                            <td class="act">
                                <x-menu label="Aktionen für {{ $withdrawal->withdrawal_number }}">
                                    <a href="{{ $showUrl }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    @unless ($isSales)
                                        <a class="nurh" href="{{ route('branch-withdrawals.delivery-note', $withdrawal) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>Filial-Lieferschein PDF</a>
                                    @endunless
                                    @if ($canEdit)
                                        <a href="{{ route($routePrefix.'edit', $withdrawal) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                    @endif
                                    @if ($isWarehouse && in_array($withdrawal->status, [BranchWithdrawal::STATUS_IN_PROGRESS, BranchWithdrawal::STATUS_ISSUED], true))
                                        <a href="{{ $showUrl }}#status"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Status ändern</a>
                                    @endif
                                    @if ($isManager)
                                        <hr>
                                        <form method="POST" action="{{ route('branch-withdrawals.destroy', $withdrawal) }}" data-confirm="Filialausgang {{ $withdrawal->withdrawal_number }} wirklich löschen?|Bereits ausgegebene Mengen werden automatisch zurückgebucht.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="bad"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                                        </form>
                                    @endif
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <x-no-results :active="$filterActive" :action="$indexUrl" title="Noch keine Filialausgänge vorhanden." />
        @endif
        {{ $withdrawals->links() }}
    </div>
</x-layouts.premium>
