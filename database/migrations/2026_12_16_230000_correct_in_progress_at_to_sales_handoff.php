<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP C: Das Übergabedatum an das Lager (`in_progress_at`) ist das feste
 * Lieferscheindatum. Maßgeblich ist die letzte Übergabe aus dem Verkauf
 * (Status „Angebot“ → „In Bearbeitung“), nicht ein späteres Zurücksetzen
 * innerhalb des Lagers (z. B. „Abholbereit“ → „In Bearbeitung“).
 *
 * Korrigiert nur `in_progress_at` von Angeboten, für die das
 * Aktivitätsprotokoll eine solche Übergabe enthält.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('offers', 'in_progress_at') || ! Schema::hasTable('activity_logs')) {
            return;
        }

        $offerIds = DB::table('offers')->whereNotNull('in_progress_at')->pluck('id');

        foreach ($offerIds->chunk(200) as $chunk) {
            $handoffs = DB::table('activity_logs')
                ->where('action', 'offer.status.updated')
                ->where('entity', 'Offer')
                ->whereIn('entity_id', $chunk->all())
                ->where('properties->new_status', 'in_progress')
                ->where('properties->old_status', 'offer')
                ->groupBy('entity_id')
                ->selectRaw('entity_id, MAX(created_at) AS handed_over_at')
                ->pluck('handed_over_at', 'entity_id');

            foreach ($handoffs as $offerId => $handedOverAt) {
                DB::table('offers')
                    ->where('id', $offerId)
                    ->where('in_progress_at', '!=', $handedOverAt)
                    ->update(['in_progress_at' => $handedOverAt]);
            }
        }
    }

    public function down(): void
    {
        // Datenkorrektur; Ursprungswerte liegen im Backup vor der Migration.
    }
};
