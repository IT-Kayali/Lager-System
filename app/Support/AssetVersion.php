<?php

namespace App\Support;

/**
 * Hängt an eigene CSS- und JavaScript-Dateien den Stand der Datei an.
 *
 * Der Webserver sendet für diese Dateien keine Cache-Vorgabe. Ohne Version
 * kann ein Browser nach einem Update deshalb noch die alte Datei anzeigen.
 */
final class AssetVersion
{
    public static function url(string $assetUrl): string
    {
        $path = parse_url($assetUrl, PHP_URL_PATH);

        if (! is_string($path) || preg_match('#/((?:css|js)/[A-Za-z0-9_./-]+\.(?:css|js))$#', $path, $match) !== 1 || str_contains($match[1], '..')) {
            return $assetUrl;
        }

        $modifiedAt = @filemtime(public_path($match[1]));

        return $modifiedAt === false
            ? $assetUrl
            : strtok($assetUrl, '?').'?v='.$modifiedAt;
    }
}
