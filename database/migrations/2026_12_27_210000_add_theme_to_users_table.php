<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Eigene Wahl für helles oder dunkles Design; leer bedeutet Standard (dunkel). */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'theme')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('theme', 10)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'theme')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('theme');
        });
    }
};
