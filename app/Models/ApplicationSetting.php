<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationSetting extends Model
{
    public const DEFAULT_BUTTON_THEME = [
        'primary_button_background' => '#D4B65C',
        'primary_button_text' => '#1F1804',
        'secondary_button_background' => '#111111',
        'secondary_button_text' => '#FFFFFF',
    ];

    protected $fillable = ['key', 'value', 'type', 'description'];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    public static function putValue(string $key, mixed $value, string $type = 'string', ?string $description = null): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value, 'type' => $type, 'description' => $description]
        );
    }

    public static function reservationHours(): int
    {
        return max(1, min(720, (int) static::getValue('reservation_hours', 72)));
    }

    public static function offerNumberPattern(): string
    {
        $pattern = strtoupper(trim((string) static::getValue('offer_number_start', '00111')));

        return preg_match('/^[A-Z0-9_-]*\d+$/', $pattern) === 1 ? $pattern : '00111';
    }

    public static function offerNumberParts(): array
    {
        $pattern = static::offerNumberPattern();
        preg_match('/^(.*?)(\d+)$/', $pattern, $matches);

        return [
            'prefix' => $matches[1] ?? '',
            'number' => (int) ($matches[2] ?? 111),
            'digits' => strlen($matches[2] ?? '00111'),
        ];
    }

    public static function offerNumberStart(): int
    {
        return static::offerNumberParts()['number'];
    }

    public static function offerNumberDigits(): int
    {
        return static::offerNumberParts()['digits'];
    }

    public static function lowStockWarningPercentage(): float
    {
        return max(0, min(1000, (float) static::getValue('low_stock_warning_percentage', 10)));
    }

    public static function defaultBatchExpiryMonths(): int
    {
        return max(1, min(240, (int) static::getValue('default_batch_expiry_months', 24)));
    }

    public static function backupAutomaticEnabled(): bool
    {
        return filter_var(
            static::getValue('backup_automatic_enabled', false),
            FILTER_VALIDATE_BOOL
        );
    }

    public static function backupAutomaticInterval(): string
    {
        $value = (string) static::getValue(
            'backup_automatic_interval',
            'daily'
        );

        return in_array(
            $value,
            ['6_hours', '12_hours', 'daily', 'weekly'],
            true
        ) ? $value : 'daily';
    }

    public static function backupAutomaticIntervalHours(): int
    {
        return match (static::backupAutomaticInterval()) {
            '6_hours' => 6,
            '12_hours' => 12,
            'weekly' => 168,
            default => 24,
        };
    }

    public static function backupAutomaticRetention(): int
    {
        return max(
            1,
            min(
                90,
                (int) static::getValue(
                    'backup_automatic_retention',
                    14
                )
            )
        );
    }

    public static function buttonThemeDefaults(): array
    {
        return self::DEFAULT_BUTTON_THEME;
    }

    public static function buttonTheme(): array
    {
        $stored = static::query()->whereIn('key', array_keys(self::DEFAULT_BUTTON_THEME))->pluck('value', 'key');
        $theme = [];
        foreach (self::DEFAULT_BUTTON_THEME as $key => $default) {
            $theme[$key] = static::normalizeHexColor($stored->get($key), $default);
        }

        return $theme;
    }

    public static function siteName(): string
    {
        $fallback = (string) config('app.name', 'Lagerverwaltung');

        return trim((string) static::getValue('site_name', $fallback)) ?: $fallback;
    }

    public static function siteFaviconPath(): ?string
    {
        $path = trim((string) static::getValue('site_favicon_path', ''));

        return $path !== '' ? $path : null;
    }

    public static function loginBackgroundPath(): ?string
    {
        $path = trim((string) static::getValue('login_background_path', ''));

        return $path !== '' ? $path : null;
    }

    public static function loginLogoPath(): ?string
    {
        $path = trim((string) static::getValue('login_logo_path', ''));

        return $path !== '' ? $path : null;
    }

    public static function loginEyebrow(): string
    {
        return trim((string) static::getValue('login_eyebrow', 'Sicherer Zugriff')) ?: 'Sicherer Zugriff';
    }

    public static function loginTitle(): string
    {
        return trim((string) static::getValue('login_title', 'Alles im Lager sofort im Blick.')) ?: 'Alles im Lager sofort im Blick.';
    }

    public static function loginSubtitle(): string
    {
        return trim((string) static::getValue('login_subtitle', 'Modernes Dashboard für Bestände, Angebote, Rechnungen und Warnungen — schnell, klar und sicher.')) ?: 'Modernes Dashboard für Bestände, Angebote, Rechnungen und Warnungen — schnell, klar und sicher.';
    }

    private static function normalizeHexColor(mixed $value, string $default): string
    {
        $color = strtoupper(trim((string) $value));

        return preg_match('/^#[0-9A-F]{6}$/', $color) === 1 ? $color : strtoupper($default);
    }
}
