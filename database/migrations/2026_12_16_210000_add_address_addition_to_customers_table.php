<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP17: Adresszusatz (z. B. c/o-Angabe, Apartment, Hinterhaus) für
 * Rechnungs- und Lieferadresse. Optionale Felder; bestehende Kundendaten
 * bleiben unverändert (NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'billing_address_addition')) {
                $table->string('billing_address_addition')->nullable()->after('billing_house_number');
            }

            if (! Schema::hasColumn('customers', 'delivery_address_addition')) {
                $table->string('delivery_address_addition')->nullable()->after('delivery_house_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            foreach (['billing_address_addition', 'delivery_address_addition'] as $column) {
                if (Schema::hasColumn('customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
