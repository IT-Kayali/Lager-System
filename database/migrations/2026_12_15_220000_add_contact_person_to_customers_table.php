<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP09: Firmenname und Kundenname trennen.
 *
 * Fügt ein optionales Feld für den Kundennamen (Ansprechpartner) hinzu,
 * getrennt vom bisherigen Firmennamen. Bestehende Kundendatensätze bleiben
 * unverändert; `company_name` enthält weiterhin den historisch erfassten
 * Wert (teils bereits mit Firmen- und Kundenname kombiniert).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'contact_person')) {
                $table->string('contact_person')->nullable()->after('company_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (Schema::hasColumn('customers', 'contact_person')) {
                $table->dropColumn('contact_person');
            }
        });
    }
};
