<?php

use Illuminate\Support\Facades\File;

test('productive browser views contain no inline style blocks', function () {
    $views = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), '.blade.php'))
        ->reject(function ($file) {
            $path = str_replace('\\', '/', $file->getPathname());

            return str_contains($path, '/resources/views/pdf/')
                || str_ends_with($path, '/resources/views/welcome.blade.php')
                || str_ends_with($path, '/resources/views/styles/login.blade.php');
        });

    $violations = [];

    foreach ($views as $view) {
        $content = File::get($view->getPathname());

        if (preg_match('/<style\\b/i', $content) === 1) {
            $violations[] = str_replace(resource_path('views') . DIRECTORY_SEPARATOR, '', $view->getPathname());
        }
    }

    expect($violations)->toBe([]);
});

test('premium layout loads CSP safe external style bundles from the head', function () {
    $layout = File::get(resource_path('views/components/layouts/premium.blade.php'));

    expect($layout)
        ->not->toContain('<style')
        ->toContain("asset('css/csp/dynamic-attributes.css')")
        ->toContain("asset('css/erp.css')")
        ->toContain("route('application.theme.css')")
        ->toContain("route('erp.colors.css')");

    foreach (["asset('css/csp/dynamic-attributes.css')", "asset('css/erp.css')", "route('application.theme.css')", "route('erp.colors.css')"] as $stylesheet) {
        expect(strpos($layout, $stylesheet))->toBeLessThan(strpos($layout, '</head>'));
    }
});

test('dynamic theme styles are delivered by same-origin stylesheet endpoints', function () {
    $this->get(route('application.theme.css'))
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8')
        ->assertSee('--premium-primary-button-bg', false)
        ->assertSee('--premium-secondary-button-text', false);

    $this->get(route('login.styles'))
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8')
        ->assertSee('.login-page', false)
        ->assertSee('.login-card', false);
});

test('login page loads its styles externally', function () {
    $view = File::get(resource_path('views/pages/auth/login.blade.php'));
    $layout = File::get(resource_path('views/components/layouts/login.blade.php'));

    expect($view)
        ->not->toContain('<style')
        ->toContain('<x-layouts.login');

    expect($layout)
        ->not->toContain('<style')
        ->not->toContain('<script')
        ->toContain("asset('css/erp.css')");
});

test('productive browser views contain no inline style attributes', function () {
    $views = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), '.blade.php'))
        ->reject(function ($file) {
            $path = str_replace('\\', '/', $file->getPathname());

            return str_contains($path, '/resources/views/pdf/')
                || str_ends_with($path, '/resources/views/welcome.blade.php')
                || str_ends_with($path, '/resources/views/styles/login.blade.php');
        });

    $violations = [];

    foreach ($views as $view) {
        $content = File::get($view->getPathname());

        if (preg_match('/(?:^|\\s)(?:style|:style)\\s*=/mi', $content) === 1) {
            $violations[] = str_replace(resource_path('views') . DIRECTORY_SEPARATOR, '', $view->getPathname());
        }
    }

    expect($violations)->toBe([]);
});

test('browser runtimes do not create inline styles or mutate element style properties', function () {
    $files = [
        resource_path('js/app.js'),
        resource_path('js/searchable-selects.js'),
        public_path('js/csp-shared-runtime.js'),
        public_path('js/premium-layout-runtime.js'),
        public_path('js/offers-editor-runtime.js'),
    ];

    foreach ($files as $file) {
        $content = File::get($file);

        expect($content)
            ->not->toMatch('/\\.style(?:\\.|\\[)/')
            ->not->toMatch('/createElement\\(\\s*[\'"]style[\'"]\\s*\\)/')
            ->not->toMatch('/setAttribute\\(\\s*[\'"]style[\'"]/');
    }
});

test('dynamic style state is represented by data attributes and external CSS', function () {
    $styles = File::get(public_path('css/csp/dynamic-attributes.css'));
    $groupBadge = File::get(resource_path('views/components/customer-group-badge.blade.php'));
    $categoryForm = File::get(resource_path('views/pages/product-categories/_form.blade.php'));
    $twoFactor = File::get(resource_path('views/pages/settings/⚡two-factor-setup-modal.blade.php'));

    expect($styles)
        ->toContain('attr(data-csp-badge-bg type(<color>)')
        ->toContain('attr(data-csp-color type(<color>)')
        ->toContain('attr(data-csp-left type(<length>)')
        ->toContain('.csp-toast-out')
        ->toContain('.csp-hidden');

    // Farben kommen als Klasse aus /farben.css, nicht als style-Attribut.
    expect($groupBadge)
        ->toContain('colorClass()')
        ->not->toContain('style=');

    expect($categoryForm)
        ->toContain('type="color"')
        ->not->toContain('style=');

    expect($twoFactor)
        ->toContain('csp-qr-dark')
        ->not->toContain(':style=');
});

test('every extracted static style key has a matching external CSS rule', function () {
    $styles = File::get(public_path('css/erp.css'));
    $missing = [];

    foreach (File::allFiles(resource_path('views')) as $view) {
        if (! str_ends_with($view->getFilename(), '.blade.php')) {
            continue;
        }

        $content = File::get($view->getPathname());

        preg_match_all('/data-csp-style="([^"]+)"/', $content, $matches);

        foreach ($matches[1] as $key) {
            if (! str_contains($styles, '[data-csp-style="' . $key . '"]')) {
                $missing[] = $key;
            }
        }
    }

    expect(array_values(array_unique($missing)))->toBe([]);
});

test('customer group and category colors are delivered by a same-origin stylesheet', function () {
    $group = App\Models\CustomerGroup::query()->create(['name' => 'Farbtest', 'slug' => 'farbtest', 'color' => '#009D27']);
    $user = App\Models\User::factory()->create(['role' => App\Models\User::ROLE_SALES, 'is_active' => true]);

    $this->actingAs($user)->get(route('erp.colors.css'))
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8')
        ->assertSee('.kg-'.$group->id.'{', false);
});
