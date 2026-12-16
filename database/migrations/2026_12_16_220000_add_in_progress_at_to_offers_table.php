<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP A: Bearbeitungsdatum – Zeitpunkt, zu dem ein Angebot an das Lager
 * übergeben wurde (Status „In Bearbeitung“).
 *
 * Bestehende Angebote im Lagerablauf (in Bearbeitung, abholbereit, erledigt)
 * erhalten den Zeitpunkt der letzten Übergabe aus dem Aktivitätsprotokoll
 * (`offer.status.updated` mit new_status = in_progress). Andere Spalten und
 * Zeitstempel bleiben unverändert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            if (! Schema::hasColumn('offers', 'in_progress_at')) {
                $table->timestamp('in_progress_at')->nullable()->after('status_changed_at');
            }
        });

        if (! Schema::hasTable('activity_logs')) {
            return;
        }

        $offerIds = DB::table('offers')
            ->whereIn('status', ['in_progress', 'ready', 'completed'])
            ->whereNull('in_progress_at')
            ->pluck('id');

        foreach ($offerIds->chunk(200) as $chunk) {
            $handoffs = DB::table('activity_logs')
                ->where('action', 'offer.status.updated')
                ->where('entity', 'Offer')
                ->whereIn('entity_id', $chunk->all())
                ->where('properties->new_status', 'in_progress')
                ->groupBy('entity_id')
                ->selectRaw('entity_id, MAX(created_at) AS handed_over_at')
                ->pluck('handed_over_at', 'entity_id');

            foreach ($handoffs as $offerId => $handedOverAt) {
                DB::table('offers')->where('id', $offerId)->update(['in_progress_at' => $handedOverAt]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            if (Schema::hasColumn('offers', 'in_progress_at')) {
                $table->dropColumn('in_progress_at');
            }
        });
    }
};
