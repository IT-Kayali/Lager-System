<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerGroup extends Model
{
    public const GOLD = 'gold';
    public const SILVER = 'silver';
    public const DIAMOND = 'diamond';

    public const DEFAULT_COLORS = [
        self::GOLD => '#D4AD16',
        self::SILVER => '#9CA3AF',
        self::DIAMOND => '#2563EB',
    ];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'color',
        'text_color',
    ];

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE slug WHEN 'gold' THEN 1 WHEN 'silver' THEN 2 WHEN 'diamond' THEN 3 ELSE 4 END")
            ->orderBy('name');
    }

    public function displayColor(): string
    {
        $color = strtoupper((string) $this->color);

        if (preg_match('/^#[0-9A-F]{6}$/', $color) === 1) {
            return $color;
        }

        return self::DEFAULT_COLORS[$this->slug] ?? '#475569';
    }

    /**
     * Farbton und Sättigung der gespeicherten Gruppenfarbe. Die Helligkeit gibt das
     * Design vor, damit jede Gruppe hell wie dunkel lesbar bleibt.
     *
     * @return array{0: int, 1: int}
     */
    public function hueSaturation(): array
    {
        [$r, $g, $b] = array_map(fn (string $part) => hexdec($part) / 255, str_split(ltrim($this->displayColor(), '#'), 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;

        if ($delta <= 0) {
            return [0, 0];
        }

        $lightness = ($max + $min) / 2;
        $hue = match (true) {
            $max === $r => fmod(($g - $b) / $delta + 6, 6),
            $max === $g => ($b - $r) / $delta + 2,
            default => ($r - $g) / $delta + 4,
        };

        return [(int) round($hue * 60), min(72, (int) round($delta / (1 - abs(2 * $lightness - 1)) * 100))];
    }

    /** CSS-Klasse mit der Gruppenfarbe aus /farben.css. */
    public function colorClass(): string
    {
        return 'gr kg-'.$this->getKey();
    }

    public function automaticTextColor(): string
    {
        $hex = ltrim($this->displayColor(), '#');
        $red = hexdec(substr($hex, 0, 2));
        $green = hexdec(substr($hex, 2, 2));
        $blue = hexdec(substr($hex, 4, 2));
        $luminance = (($red * 299) + ($green * 587) + ($blue * 114)) / 1000;

        return $luminance >= 150 ? '#111827' : '#FFFFFF';
    }

    public function textColor(): string
    {
        $color = strtoupper((string) $this->text_color);

        if (preg_match('/^#[0-9A-F]{6}$/', $color) === 1) {
            return $color;
        }

        return $this->automaticTextColor();
    }

    public function usesAutomaticTextColor(): bool
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $this->text_color) !== 1;
    }

    public function badgeStyle(): string
    {
        $color = $this->displayColor();

        return "background-color: {$color}; color: {$this->textColor()}; border-color: {$color};";
    }
}
