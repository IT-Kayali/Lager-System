<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Neues Design: Die primären Buttons bekommen den Goldton des Logos.
 *
 * Geändert wird nur, wenn noch einer der bisherigen Gelbtöne gespeichert ist.
 * Eine vom Administrator selbst gewählte andere Farbe bleibt erhalten.
 */
return new class extends Migration
{
    private const PREVIOUS = ['#F1E0A7', '#D4AA20'];

    private const GOLD = '#D4B65C';

    public function up(): void
    {
        if (! Schema::hasTable('application_settings') || ! in_array(strtoupper((string) $this->value('primary_button_background')), self::PREVIOUS, true)) {
            return;
        }

        $this->store('primary_button_background', self::GOLD);
        $this->store('primary_button_text', '#1F1804');
    }

    public function down(): void
    {
        if (! Schema::hasTable('application_settings') || $this->value('primary_button_background') !== self::GOLD) {
            return;
        }

        $this->store('primary_button_background', '#F1E0A7');
        $this->store('primary_button_text', '#171716');
    }

    private function value(string $key): ?string
    {
        return DB::table('application_settings')->where('key', $key)->value('value');
    }

    private function store(string $key, string $value): void
    {
        DB::table('application_settings')->where('key', $key)->update(['value' => $value, 'updated_at' => now()]);
    }
};
