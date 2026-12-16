<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerWalletTransaction;
use App\Services\SystemWriteLock;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ERP12: Alle automatisch vom System erzeugten Kundenguthaben-Buchungen
 * entfernen. Manuelle Buchungen bleiben erhalten; deren "Saldo danach"
 * wird neu berechnet. Ohne --apply wird nur eine Vorschau erzeugt.
 */
class RemoveAutomaticWalletTransactions extends Command
{
    public const AUTOMATIC_TYPES = [
        CustomerWalletTransaction::TYPE_OFFER_DEBIT,
        CustomerWalletTransaction::TYPE_OFFER_PAYMENT_CREDIT,
        CustomerWalletTransaction::TYPE_OFFER_CANCEL_ADJUSTMENT,
    ];

    public const MANUAL_TYPES = [
        CustomerWalletTransaction::TYPE_MANUAL_CREDIT,
        CustomerWalletTransaction::TYPE_MANUAL_DEBIT,
    ];

    protected $signature = 'customers:wallet-remove-automatic
        {--csv= : Vorschau bzw. gelöschte Buchungen als CSV speichern (Pfad außerhalb des Repositorys)}
        {--apply : Buchungen tatsächlich löschen}
        {--force : Sicherheitsabfrage bei --apply überspringen}';

    protected $description = 'ERP12: Automatische Kundenguthaben-Buchungen entfernen, manuelle behalten (Standard: nur Vorschau)';

    public function handle(SystemWriteLock $writeLock): int
    {
        $plan = $this->plan();

        $this->table(
            ['Kunde', 'Name', 'Saldo alt', 'Auto. Buchungen', 'Auto. Summe', 'Manuelle Buchungen', 'Saldo neu'],
            $plan['customers']->map(fn (array $row) => [
                $row['customer_number'],
                mb_strimwidth($row['name'], 0, 34, '…'),
                $this->money($row['balance_old']),
                $row['automatic_count'],
                $this->money($row['automatic_sum']),
                $row['manual_count'],
                $this->money($row['balance_new']),
            ])->all()
        );

        $this->line(sprintf(
            'Automatische Buchungen: %d (Summe %s €) bei %d Kunden | Manuelle Buchungen bleiben: %d',
            $plan['transactions']->count(),
            $this->money((float) $plan['transactions']->sum('amount')),
            $plan['customers']->where('automatic_count', '>', 0)->count(),
            $plan['manual_count'],
        ));

        if ($csv = $this->option('csv')) {
            $this->writeCsv((string) $csv, $plan['transactions']);
            $this->info('CSV gespeichert: '.$csv);
        }

        if (! $this->option('apply')) {
            $this->info('Vorschau ohne Datenänderung. Zum Löschen --apply verwenden.');

            return self::SUCCESS;
        }

        if ($plan['transactions']->isEmpty()) {
            $this->info('Keine automatischen Buchungen vorhanden.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Sollen '.$plan['transactions']->count().' automatische Buchungen endgültig gelöscht werden?')) {
            $this->warn('Abgebrochen. Es wurde nichts geändert.');

            return self::FAILURE;
        }

        $handle = $writeLock->acquireShared();

        try {
            $result = DB::transaction(fn () => $this->apply($plan), 5);
        } finally {
            $writeLock->release($handle);
        }

        $this->info(sprintf(
            'Gelöscht: %d automatische Buchungen (Summe %s €) | Kunden betroffen: %d | Manuelle Buchungen neu saldiert: %d',
            $result['deleted'],
            $this->money($result['sum']),
            $result['customers'],
            $result['manual_rebalanced'],
        ));

        return self::SUCCESS;
    }

    /**
     * @return array{transactions: Collection<int, CustomerWalletTransaction>, customers: Collection<int, array<string, mixed>>, manual_count: int}
     */
    private function plan(): array
    {
        $transactions = CustomerWalletTransaction::query()
            ->with(['customer:id,customer_number,company_name,contact_person', 'offer:id,offer_number'])
            ->whereIn('type', self::AUTOMATIC_TYPES)
            ->orderBy('customer_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $customerIds = $transactions->pluck('customer_id')->unique()->values();
        $manual = CustomerWalletTransaction::query()
            ->whereIn('customer_id', $customerIds)
            ->whereIn('type', self::MANUAL_TYPES)
            ->selectRaw('customer_id, count(*) as aggregate_count, sum(amount) as aggregate_sum')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $customers = $transactions->groupBy('customer_id')->map(function (Collection $rows, $customerId) use ($manual) {
            $customer = $rows->first()->customer;
            $automaticSum = round((float) $rows->sum('amount'), 2);
            $manualSum = round((float) ($manual[$customerId]->aggregate_sum ?? 0), 2);

            return [
                'customer_id' => (int) $customerId,
                'customer_number' => (string) ($customer?->customer_number ?? $customerId),
                'name' => trim((string) $customer?->company_name.' '.($customer?->contact_person ? '/ '.$customer->contact_person : '')),
                'balance_old' => round($automaticSum + $manualSum, 2),
                'automatic_count' => $rows->count(),
                'automatic_sum' => $automaticSum,
                'manual_count' => (int) ($manual[$customerId]->aggregate_count ?? 0),
                'balance_new' => $manualSum,
            ];
        })->values();

        return [
            'transactions' => $transactions,
            'customers' => $customers,
            'manual_count' => CustomerWalletTransaction::query()->whereIn('type', self::MANUAL_TYPES)->count(),
        ];
    }

    /**
     * @return array{deleted: int, sum: float, customers: int, manual_rebalanced: int}
     */
    private function apply(array $plan): array
    {
        $plannedIds = $plan['transactions']->pluck('id')->sort()->values()->all();
        $customerIds = $plan['transactions']->pluck('customer_id')->unique()->sort()->values()->all();

        Customer::query()->whereIn('id', $customerIds)->orderBy('id')->lockForUpdate()->get(['id']);

        $current = CustomerWalletTransaction::query()
            ->whereIn('type', self::AUTOMATIC_TYPES)
            ->lockForUpdate()
            ->get();

        if ($current->pluck('id')->sort()->values()->all() !== $plannedIds) {
            throw new RuntimeException('Die automatischen Buchungen haben sich seit der Vorschau geändert. Bitte erneut ausführen.');
        }

        $deletedRows = $current->map(fn (CustomerWalletTransaction $row) => [
            'id' => $row->id,
            'customer_id' => $row->customer_id,
            'offer_id' => $row->offer_id,
            'type' => $row->type,
            'amount' => (string) $row->amount,
            'balance_after' => (string) $row->balance_after,
            'note' => $row->note,
            'created_at' => $row->created_at?->toDateTimeString(),
        ])->values()->all();

        $sum = round((float) $current->sum('amount'), 2);
        $deleted = CustomerWalletTransaction::query()->whereKey($plannedIds)->delete();

        $rebalanced = 0;

        foreach ($customerIds as $customerId) {
            $running = 0.0;

            CustomerWalletTransaction::query()
                ->where('customer_id', $customerId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->each(function (CustomerWalletTransaction $row) use (&$running, &$rebalanced) {
                    $running = round($running + (float) $row->amount, 2);

                    if (abs((float) $row->balance_after - $running) > 0.004) {
                        CustomerWalletTransaction::query()->whereKey($row->id)->update(['balance_after' => $running]);
                        $rebalanced++;
                    }
                });
        }

        ActivityLog::record('customers.wallet_automatic_removed', null, [
            'deleted' => $deleted,
            'sum' => $sum,
            'customers' => $plan['customers']->map(fn (array $row) => [
                'customer_number' => $row['customer_number'],
                'balance_old' => $row['balance_old'],
                'balance_new' => $row['balance_new'],
            ])->all(),
            'manual_rebalanced' => $rebalanced,
            'deleted_transactions' => $deletedRows,
        ]);

        return [
            'deleted' => $deleted,
            'sum' => $sum,
            'customers' => count($customerIds),
            'manual_rebalanced' => $rebalanced,
        ];
    }

    private function money(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    private function writeCsv(string $path, Collection $transactions): void
    {
        $handle = fopen($path, 'w');
        if ($handle === false) {
            throw new RuntimeException('CSV-Datei kann nicht geschrieben werden: '.$path);
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['ID', 'Datum', 'Kundennummer', 'Kunde', 'Angebot', 'Art', 'Betrag', 'Saldo danach', 'Notiz'], ';', '"', '');

        foreach ($transactions as $row) {
            fputcsv($handle, [
                $row->id,
                $row->created_at?->format('d.m.Y H:i:s'),
                $row->customer?->customer_number,
                $row->customer?->company_name,
                $row->offer?->offer_number,
                $row->type,
                str_replace('.', ',', (string) $row->amount),
                str_replace('.', ',', (string) $row->balance_after),
                $row->note,
            ], ';', '"', '');
        }

        fclose($handle);
    }
}
