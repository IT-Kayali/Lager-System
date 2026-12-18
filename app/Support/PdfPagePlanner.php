<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Verteilt Produktzeilen und Hinweiszeilen dynamisch auf A4-Seiten.
 *
 * Grundlage sind die tatsächlich von Dompdf gemessenen Höhen (in mm) der
 * jeweiligen Vorlage. Seiten werden bis kurz vor die Fußzeile gefüllt; nur
 * die letzte Seite hält zusätzlich Platz für Abschlussblöcke frei (z. B.
 * Eigentumsvorbehalt). Passt der Schluss nicht, wandern die letzten Blöcke
 * auf eine neue Seite.
 */
final class PdfPagePlanner
{
    /**
     * @param  list<array{kind: 'item'|'note', value: mixed, height: float}>  $blocks
     * @param  array{first_top: float, next_top: float, bottom: float, last_bottom: float, table_header: float, note_start: float}  $profile
     * @return Collection<int, array{first: bool, items: Collection, note_lines: list<string>, note_continued: bool, used_mm: float, available_mm: float}>
     */
    public static function plan(array $blocks, array $profile, string $oversizedMessage): Collection
    {
        /** @var list<list<array{kind: string, value: mixed, height: float}>> $pages */
        $pages = [[]];

        $noteHeight = self::used(array_values(array_filter($blocks, fn (array $block) => $block['kind'] === 'note')), $profile);
        $keepNoteTogether = $noteHeight > 0.0 && $noteHeight <= $profile['bottom'] - $profile['next_top'];

        foreach ($blocks as $block) {
            $index = count($pages) - 1;

            if (self::used(array_merge($pages[$index], [$block]), $profile) > self::bottom($index, false, $profile)) {
                if ($pages[$index] === [] || self::used([$block], $profile) > $profile['bottom'] - $profile['next_top']) {
                    throw new \RuntimeException($oversizedMessage);
                }

                // Ein Hinweis, der auf eine Seite passt, wird nicht zerteilt.
                $moved = [];
                if ($block['kind'] === 'note' && $keepNoteTogether) {
                    while (($last = end($pages[$index])) !== false && $last['kind'] === 'note') {
                        array_unshift($moved, array_pop($pages[$index]));
                    }
                }

                $pages[] = $moved;
                $index++;
            }

            $pages[$index][] = $block;
        }

        // Letzte Seite: Platz für die Abschlussblöcke freihalten. Die bisherige
        // Seite bleibt so voll wie möglich; auf die neue letzte Seite wandert nur
        // die letzte Position bzw. der Hinweis dieser Seite (zusammenhängend).
        while (true) {
            $index = count($pages) - 1;
            if (self::used($pages[$index], $profile) <= self::bottom($index, true, $profile)) {
                break;
            }

            // Vorlagen mit festem Seitenaufbau (Angebote/Rechnungen): volle Seiten
            // bleiben voll, der Abschluss (Summe) erhält eine eigene Seite.
            if (! empty($profile['closing_on_own_page'])) {
                $pages[] = [];
                break;
            }

            $carry = [];
            $last = end($pages[$index]);

            if ($last !== false && $last['kind'] === 'note') {
                while (($block = end($pages[$index])) !== false && $block['kind'] === 'note') {
                    array_unshift($carry, array_pop($pages[$index]));
                }
                // Sehr langer Hinweis: nur so viel mitnehmen, wie auf eine Seite passt.
                while (count($carry) > 1 && self::used($carry, $profile) > $profile['last_bottom'] - $profile['next_top']) {
                    $pages[$index][] = array_shift($carry);
                }
            } elseif ($last !== false) {
                $carry[] = array_pop($pages[$index]);
            }

            if ($pages[$index] === []) {
                // Einzelner Block berührt die Abschlusszone: eigene Abschlussseite.
                $pages[$index] = $carry;
                $pages[] = [];
                break;
            }

            $pages[] = $carry;
        }

        $noteStarted = false;
        $lastIndex = count($pages) - 1;

        return collect($pages)->map(function (array $blocks, int $index) use ($profile, $lastIndex, &$noteStarted) {
            $items = collect();
            $noteLines = [];
            $continued = false;

            foreach ($blocks as $block) {
                if ($block['kind'] === 'item') {
                    $items->push($block['value']);
                    continue;
                }
                if ($noteLines === []) {
                    $continued = $noteStarted;
                }
                $noteLines[] = $block['value'];
                $noteStarted = true;
            }

            return [
                'first' => $index === 0,
                'items' => $items,
                'note_lines' => $noteLines,
                'note_continued' => $continued,
                'used_mm' => round(self::used($blocks, $profile), 2),
                'available_mm' => self::bottom($index, $index === $lastIndex, $profile),
            ];
        })->values();
    }

    private static function used(array $blocks, array $profile): float
    {
        $used = 0.0;
        $hasItem = false;
        $hasNote = false;

        foreach ($blocks as $block) {
            if ($block['kind'] === 'item' && ! $hasItem) {
                $used += $profile['table_header'];
                $hasItem = true;
            }
            if ($block['kind'] === 'note' && ! $hasNote) {
                $used += $profile['note_start'];
                $hasNote = true;
            }
            $used += $block['height'];
        }

        return $used;
    }

    private static function top(int $index, array $profile): float
    {
        return $index === 0 ? $profile['first_top'] : $profile['next_top'];
    }

    /** Verfügbare Höhe ab Inhaltsbeginn der Seite bis zur unteren Grenze. */
    private static function bottom(int $index, bool $last, array $profile): float
    {
        return ($last ? $profile['last_bottom'] : $profile['bottom']) - self::top($index, $profile);
    }
}
