<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['product_price_tiers', 'manual_price_rules'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->decimal('price', 15, 5)->nullable()->default(null)->change();
            });
            DB::table($name)->where('price', 0)->update(['price' => null]);
        }
    }

    public function down(): void
    {
        foreach (['product_price_tiers', 'manual_price_rules'] as $name) {
            DB::table($name)->whereNull('price')->update(['price' => 0]);
            Schema::table($name, function (Blueprint $table): void {
                $table->decimal('price', 15, 5)->nullable(false)->default(0)->change();
            });
        }
    }
};
