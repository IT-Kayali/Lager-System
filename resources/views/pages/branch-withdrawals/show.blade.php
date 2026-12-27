@php
    use App\Models\BranchWithdrawal;
    use App\Support\Ui;

    $isSales = (bool) auth()->user()?->isSales();
    $isManager = (bool) auth()->user()?->isManager();
    $isWarehouse = (bool) auth()->user()?->isWarehouse();
    $routePrefix = $isSales ? 'sales.branch-withdrawals.' : 'branch-withdrawals.';
    $canEdit = $isManager || ($isSales && $withdrawal->status === BranchWithdrawal::STATUS_OPEN);
    $canChangeStatus = $isWarehouse && in_array($withdrawal->status, [BranchWithdrawal::STATUS_IN_PROGRESS, BranchWithdrawal::STATUS_ISSUED], true);
@endphp

<x-layouts.premium :title="$withdrawal->withdrawal_number" :subtitle="collect([$withdrawal->branch_name, $withdrawal->created_at?->format('d.m.Y')])->filter()->implode(', ')" :back="route($routePrefix.'index')" back-label="Filialausgang">
    <x-slot:actions>
        @if ($isManager)
            <x-menu label="Weitere Aktionen" :plain="false">
                <form method="POST" action="{{ route('branch-withdrawals.destroy', $withdrawal) }}" data-confirm="Filialausgang {{ $withdrawal->withdrawal_number }} wirklich löschen?|Bereits ausgegebene Mengen werden automatisch zurückgebucht.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="bad"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                </form>
            </x-menu>
        @endif
        @if ($canEdit)
            <a @class(['btn', 'pri' => $isSales]) href="{{ route($routePrefix.'edit', $withdrawal) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
        @endif
        @unless ($isSales)
            <a class="btn pri" href="{{ route('branch-withdrawals.delivery-note', $withdrawal) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>Lieferschein</a>
        @endunless
    </x-slot:actions>

    @if ($isSales && $withdrawal->status !== BranchWithdrawal::STATUS_OPEN)
        <div class="note"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>An das Lager übergeben, vom Verkauf nicht mehr bearbeitbar.</span></div>
    @endif

    <div class="g2">
        <div class="stack">
            <x-section title="Produktpositionen">
                <table>
                    <thead><tr><th class="tz">Pos.</th><th>Produkt</th><th class="right">Menge</th></tr></thead>
                    <tbody>
                        @forelse ($withdrawal->items as $item)
                            <tr>
                                <td class="num tz">{{ $loop->iteration }}</td>
                                <td>@if ($item->product)<a class="rl" href="{{ Ui::productUrl($item->product) }}" data-row-link="{{ $item->product->name }} öffnen"><b>{{ $item->product->name }}</b></a><small>{{ Ui::productCode($item->product) }}</small>@else<b>Produkt nicht mehr vorhanden</b>@endif</td>
                                <td class="right num"><b>{{ Ui::quantity($item->quantity, $item->product?->unit) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="3">Keine Produktpositionen vorhanden.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </x-section>

            <x-section title="Interne Filialnotiz">
                <div class="row"><span @class(['g pw', 'v' => blank($withdrawal->note)])>{{ filled($withdrawal->note) ? $withdrawal->note : 'Keine Notiz hinterlegt.' }}</span></div>
            </x-section>
        </div>

        <div class="stack">
            @if ($canChangeStatus)
                <x-section id="status" title="Status ändern">
                    <form class="pad stack" method="POST" action="{{ route('branch-withdrawals.update', $withdrawal) }}">
                        @csrf
                        @method('PUT')
                        <div class="f">
                            <label for="branch-status">Status</label>
                            <select id="branch-status" name="status" class="in no-tomselect">
                                @foreach (BranchWithdrawal::statusLabels() as $statusKey => $statusText)
                                    <option value="{{ $statusKey }}" @selected($withdrawal->status === $statusKey)>{{ $statusText }}</option>
                                @endforeach
                            </select>
                            <p class="hint">„Ausgegeben“ bucht die Ware aus. Ein anderer Status bucht sie wieder zurück.</p>
                        </div>
                        <button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>Status speichern</button>
                    </form>
                </x-section>
            @endif

            <x-section title="Details">
                <x-info label="Status"><x-branch-status :status="$withdrawal->status" /></x-info>
                <x-info label="Filiale">{{ $withdrawal->branch_name }}</x-info>
                <x-info label="Erstellt von">{{ $withdrawal->user?->name ?? 'System' }}</x-info>
                <x-info label="Erstellt am">{{ $withdrawal->created_at?->format('d.m.Y, H:i') }}</x-info>
                <x-info label="Zuletzt geändert">{{ $withdrawal->updated_at?->format('d.m.Y, H:i') }}</x-info>
                @if ($withdrawal->processed_at || $withdrawal->processor)
                    <x-info label="Ausgegeben von">{{ $withdrawal->processor?->name }}</x-info>
                    <x-info label="Ausgegeben am">{{ $withdrawal->processed_at?->format('d.m.Y, H:i') }}</x-info>
                @endif
            </x-section>
        </div>
    </div>
</x-layouts.premium>
