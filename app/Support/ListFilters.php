<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Gemeinsame Filter der Listen: Zeitraum, Zahlen je Status und Telefonsuche. */
final class ListFilters
{
    public const PERIODS = [
        'today' => 'Heute',
        '7' => 'Letzte 7 Tage',
        '30' => 'Letzte 30 Tage',
        'year' => 'Dieses Jahr',
    ];

    /** Nur bekannte Zeiträume; alles andere bedeutet „Alle Zeiten“. */
    public static function periodKey(mixed $value): string
    {
        return is_scalar($value) && array_key_exists((string) $value, self::PERIODS) ? (string) $value : '';
    }

    public static function period(Builder $query, string $period, string $column = 'created_at'): Builder
    {
        $start = match ($period) {
            'today' => now()->startOfDay(),
            '7' => now()->subDays(6)->startOfDay(),
            '30' => now()->subDays(29)->startOfDay(),
            'year' => now()->startOfYear(),
            default => null,
        };

        return $start === null ? $query : $query->where($query->qualifyColumn($column), '>=', $start);
    }

    /** @return Collection<string, int> Anzahl je Wert, für die Zahlen an den Statusknöpfen. */
    public static function counts(Builder $query, string $column = 'status'): Collection
    {
        $column = $query->qualifyColumn($column);

        return (clone $query)
            ->withoutGlobalScope('table_sort')
            ->toBase()
            ->reorder()
            ->groupBy($column)
            ->selectRaw($column.' as list_value, count(*) as list_count')
            ->pluck('list_count', 'list_value')
            ->map(fn ($count) => (int) $count);
    }

    /** Telefonnummer auch ohne Leerzeichen und mit 0 statt +49 finden. */
    public static function orWherePhone(Builder $query, string $search, array $columns = ['phone']): Builder
    {
        foreach (Ui::phoneNeedles($search) as $needle) {
            foreach ($columns as $column) {
                $wrapped = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));
                $query->orWhereRaw(
                    "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$wrapped}, ' ', ''), '-', ''), '/', ''), '(', ''), ')', '') LIKE ?",
                    ["%{$needle}%"]
                );
            }
        }

        return $query;
    }
}
