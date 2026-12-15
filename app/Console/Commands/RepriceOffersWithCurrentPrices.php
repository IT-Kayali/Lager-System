<?php

namespace App\Console\Commands;

use App\Services\OfferRepricingService;
use App\Services\SystemWriteLock;
use Illuminate\Console\Command;

/**
 * ERP07: Heutige Verkaufspreise rückwirkend auf finale Bestellungen anwenden.
 * Ohne --apply wird nur eine Vorschau erzeugt (keine Datenänderung).
 */
class RepriceOffersWithCurrentPrices extends Command
{
    protected $signature = 'offers:reprice-current-prices
        {--until= : Nur Bestellungen, die bis zu diesem Datum (YYYY-MM-DD) erstellt wurden}
        {--offer=* : Nur bestimmte Angebotsnummern}
        {--csv= : Vorschau zusätzlich als CSV-Datei speichern (Pfad außerhalb des Repositorys)}
        {--apply : Änderungen tatsächlich speichern}
        {--force : Sicherheitsabfrage bei --apply überspringen}';

    protected $description = 'ERP07: Heutige Preise rückwirkend auf erledigte, stornierte und abgelaufene Bestellungen anwenden (Standard: nur Vorschau)';

    public function handle(OfferRepricingService $service, SystemWriteLock $writeLock): int
    {
        $until = $this->option('until');
        if ($until !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $until)) {
            $this->error('--until muss das Format YYYY-MM-DD haben.');

            return self::INVALID;
        }

        $plans = $service->plan([
            'until' => $until,
            'offers' => array_values(array_filter((array) $this->option('offer'))),
        ]);

        $changing = $plans->where('changed_items', '>', 0)->values();

        $this->table(
            ['Angebot', 'Status', 'Erstellt', 'Kunde', 'Pos. geändert', 'Pos. ohne Preis', 'Betrag alt', 'Betrag neu', 'Differenz'],
            $plans->map(fn (array $plan) => [
                $plan['offer_number'],
                $plan['status'],
                $plan['created_at'],
                mb_strimwidth($plan['customer'], 0, 32, '…'),
                $plan['changed_items'],
                $plan['missing_items'],
                $this->money($plan['old_total']),
                $this->money($plan['new_total']),
                $this->money($plan['new_total'] - $plan['old_total']),
            ])->all()
        );

        $oldSum = (float) $changing->sum('old_total');
        $newSum = (float) $changing->sum('new_total');

        $this->line(sprintf(
            'Bestellungen mit Änderung: %d | Positionen geändert: %d | Positionen ohne heutigen Preis (unverändert): %d',
            $changing->count(),
            $plans->sum('changed_items'),
            $plans->sum('missing_items'),
        ));
        $this->line(sprintf(
            'Summe alt: %s € | Summe neu: %s € | Differenz: %s €',
            $this->money($oldSum),
            $this->money($newSum),
            $this->money($newSum - $oldSum),
        ));
        $this->line('Kundenguthaben-Buchungen werden nicht verändert.');

        if ($csv = $this->option('csv')) {
            $this->writeCsv((string) $csv, $plans->all());
            $this->info('Vorschau gespeichert: ' . $csv);
        }

        if (! $this->option('apply')) {
            $this->info('Vorschau ohne Datenänderung. Zum Speichern --apply verwenden.');

            return self::SUCCESS;
        }

        if ($changing->isEmpty()) {
            $this->info('Keine Änderungen notwendig.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Sollen ' . $changing->count() . ' Bestellungen auf heutige Preise umgestellt werden?')) {
            $this->warn('Abgebrochen. Es wurde nichts geändert.');

            return self::FAILURE;
        }

        $handle = $writeLock->acquireShared();
        $applied = 0;
        $appliedOld = 0.0;
        $appliedNew = 0.0;

        try {
            foreach ($changing as $plan) {
                $result = $service->apply($plan['offer_id']);

                if ($result !== null) {
                    $applied++;
                    $appliedOld += $result['old_total'];
                    $appliedNew += $result['new_total'];
                    $this->line(sprintf('  %s: %s € → %s €', $result['offer_number'], $this->money($result['old_total']), $this->money($result['new_total'])));
                }
            }
        } finally {
            $writeLock->release($handle);
        }

        $this->info(sprintf(
            'Umgestellt: %d Bestellungen | alt %s € | neu %s €',
            $applied,
            $this->money($appliedOld),
            $this->money($appliedNew),
        ));

        return self::SUCCESS;
    }

    private function money(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $plans
     */
    private function writeCsv(string $path, array $plans): void
    {
        $handle = fopen($path, 'w');
        if ($handle === false) {
            throw new \RuntimeException('CSV-Datei kann nicht geschrieben werden: ' . $path);
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'Angebot', 'Status', 'Erstellt', 'Kundennummer', 'Kunde', 'Position-ID', 'Produkt', 'Menge', 'Einheit',
            'Aktion', 'Preisstufe alt', 'Einzelpreis alt', 'Positionsbetrag alt', 'Heutiger Preis', 'Preisstufe neu',
            'Positionsbetrag neu', 'Bestellbetrag alt', 'Bestellbetrag neu', 'Guthaben Belastung', 'Guthaben Zahlung', 'Guthaben Storno',
        ], ';', '"', '');

        $num = fn ($value) => $value === null ? '' : str_replace('.', ',', (string) $value);

        foreach ($plans as $plan) {
            foreach ($plan['items'] as $line) {
                fputcsv($handle, [
                    $plan['offer_number'], $plan['status'], $plan['created_at'], $plan['customer_number'], $plan['customer'],
                    $line['id'], $line['product_name'], $num($line['quantity']), $line['unit'],
                    ['change' => 'ändern', 'same' => 'unverändert', 'no_price' => 'kein heutiger Preis'][$line['action']],
                    $line['old_key'], $num($line['old_unit_price']), $num($line['old_line_total']), $num($line['current_price']),
                    $line['new_key'], $num($line['new_line_total']),
                    $num($plan['old_total']), $num($plan['new_total']),
                    $num($plan['wallet_debit']), $num($plan['wallet_payment_credit']), $num($plan['wallet_cancel_adjustment']),
                ], ';', '"', '');
            }
        }

        fclose($handle);
    }
}
