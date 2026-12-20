<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumentdatum der Angebots-PDFs: Zeitpunkt der letzten inhaltlichen
 * Bearbeitung eines Angebots (Positionen, Kunde, Preise, Versand, MwSt. …).
 * Statuswechsel und Übergaben zwischen Verkauf und Lager ändern ihn nicht.
 *
 * Bestehende Angebote erhalten den Zeitpunkt der letzten Bearbeitung aus dem
 * Aktivitätsprotokoll (`offer.updated`). Ohne Bearbeitung bleibt die Spalte
 * leer; die PDFs verwenden dann das Erstellungsdatum. Andere Spalten und
 * Zeitstempel bleiben unverändert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            if (! Schema::hasColumn('offers', 'content_updated_at')) {
                $table->timestamp('content_updated_at')->nullable()->after('in_progress_at');
            }
        });

        if (! Schema::hasTable('activity_logs')) {
            return;
        }

        $offerIds = DB::table('offers')->whereNull('content_updated_at')->pluck('id');

        foreach ($offerIds->chunk(200) as $chunk) {
            $edits = DB::table('activity_logs')
                ->where('action', 'offer.updated')
                ->where('entity', 'Offer')
                ->whereIn('entity_id', $chunk->all())
                ->groupBy('entity_id')
                ->selectRaw('entity_id, MAX(created_at) AS edited_at')
                ->pluck('edited_at', 'entity_id');

            foreach ($edits as $offerId => $editedAt) {
                DB::table('offers')->where('id', $offerId)->update(['content_updated_at' => $editedAt]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            if (Schema::hasColumn('offers', 'content_updated_at')) {
                $table->dropColumn('content_updated_at');
            }
        });
    }
};
