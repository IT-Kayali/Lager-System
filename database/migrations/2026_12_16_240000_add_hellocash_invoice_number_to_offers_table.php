<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP D: Optionale HelloCash-Rechnungsnummer pro Angebot – nur intern,
 * erscheint nicht auf PDF-Dokumenten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('hellocash_invoice_number', 100)->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('hellocash_invoice_number');
        });
    }
};
