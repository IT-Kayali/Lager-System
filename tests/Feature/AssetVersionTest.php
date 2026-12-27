<?php

use App\Support\AssetVersion;
use Illuminate\Support\Facades\File;

it('appends the file state to own css and js files', function () {
    $version = filemtime(public_path('css/erp.css'));

    expect(AssetVersion::url(asset('css/erp.css')))
        ->toBe(asset('css/erp.css').'?v='.$version)
        ->and(AssetVersion::url(asset('css/erp.css').'?v=alt'))
        ->toBe(asset('css/erp.css').'?v='.$version);
});

it('leaves unknown, foreign and unsafe paths unchanged', function () {
    foreach ([
        asset('css/gibt-es-nicht.css'),
        asset('favicon.ico'),
        asset('js/../../.env.js'),
    ] as $url) {
        expect(AssetVersion::url($url))->toBe($url);
    }
});

it('versions every own css and js file in the views', function () {
    $unversioned = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        foreach (explode("\n", $file->getContents()) as $number => $line) {
            if (preg_match('/asset\([\'"](css|js)\//', $line) === 1
                && ! str_contains($line, 'AssetVersion::url(asset(')
                && ! str_contains($line, '$runtimeScriptVersion')) {
                $unversioned[] = $file->getRelativePathname().':'.($number + 1);
            }
        }
    }

    expect($unversioned)->toBe([]);
});
