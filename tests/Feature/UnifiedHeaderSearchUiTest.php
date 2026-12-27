<?php

/** Eine Gestaltung für alle Seiten und Rollen: css/erp.css, gemeinsamer Kopf, gemeinsame Suchleiste. */
it('loads the unified app chrome and application theme globally from the premium layout head', function () {
    $layout = file_get_contents(resource_path('views/components/layouts/premium.blade.php'));

    expect($layout)
        ->toContain("route('application.theme.css')")
        ->toContain("asset('css/erp.css')")
        ->toContain("@include('partials.app-sidebar')")
        ->toContain("@include('partials.app-tabs')");
});

it('shows only page specific actions in the header of every premium page', function () {
    $layout = file_get_contents(resource_path('views/components/layouts/premium.blade.php'));
    $head = substr($layout, strpos($layout, '<div class="head">'));
    $head = substr($head, 0, strpos($head, '{{ $slot }}'));

    expect($head)
        ->toContain("{{ \$actions ?? '' }}")
        ->not->toContain('route(')
        ->not->toContain('href=');
});

it('keeps the page header and content on one shared spacing', function () {
    $styles = file_get_contents(public_path('css/erp.css'));

    expect($styles)
        ->toContain('.app{display:grid;')
        ->toContain('.head{display:flex;')
        ->toContain('margin-bottom:16px;');
});

it('covers the main search and filter toolbars with one shared design', function () {
    foreach (['offers', 'customers', 'products', 'product-categories', 'batches', 'suppliers', 'branch-withdrawals', 'warehouse-offers', 'warnings', 'security'] as $page) {
        expect(file_get_contents(resource_path("views/pages/{$page}/index.blade.php")))
            ->toContain('<x-list-tools');
    }

    expect(file_get_contents(resource_path('views/components/list-tools.blade.php')))
        ->toContain('role="search"')
        ->toContain('data-live-form');

    expect(file_get_contents(public_path('css/erp.css')))
        ->toContain('.tools{display:flex;');
});

it('keeps page specific action buttons available outside the removed global header actions', function () {
    $productPage = file_get_contents(resource_path('views/pages/products/index.blade.php'));
    $offerPage = file_get_contents(resource_path('views/pages/offers/index.blade.php'));
    $categoryPage = file_get_contents(resource_path('views/pages/product-categories/index.blade.php'));

    expect($productPage)
        ->toContain("route('products.create')")
        ->toContain('Excel exportieren')
        ->toContain('Excel importieren');

    expect($offerPage)
        ->toContain('Neues Angebot')
        ->not->toContain('PDF-Vorlagen');

    expect($categoryPage)->toContain("route('product-categories.create')");
});

it('contains responsive toolbar rules for smaller screens', function () {
    $styles = file_get_contents(public_path('css/erp.css'));

    expect($styles)
        ->toContain('@media (max-width:1180px)')
        ->toContain('@media (max-width:860px)')
        ->toContain('@media (max-width:640px)')
        ->toContain('@media (pointer:coarse)')
        ->toContain('@media (prefers-reduced-motion:reduce)');
});

it('lets the price page use the shared toolbar and form fields', function () {
    $prices = file_get_contents(resource_path('views/pages/prices/index.blade.php'));

    expect($prices)
        ->toContain('<div class="tools">')
        ->toContain('data-auto-submit')
        ->not->toContain('<div class="premium-search">');
});

it('offers dark and light design with dark as the default', function () {
    $user = App\Models\User::factory()->create(['role' => App\Models\User::ROLE_MANAGER, 'is_active' => true]);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('data-theme="dark"', false);

    $this->putJson('/konto/darstellung', ['theme' => 'light'])->assertSuccessful();
    expect($user->fresh()->designTheme())->toBe('light');

    $this->putJson('/konto/darstellung', ['theme' => 'bunt'])->assertUnprocessable();
    expect($user->fresh()->designTheme())->toBe('light');
});
