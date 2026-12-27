<?php

use App\Models\ActivityLog;
use App\Models\CustomerGroup;
use App\Models\ManualPriceRule;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPriceTier;
use App\Models\User;

// ERP 02: Preise bzw. Preisregeln eines Produkts für alle Kundengruppen übernehmen.

function applyAllGroupsFixture(): array
{
    $groups = collect(['A', 'B', 'C'])->map(fn (string $suffix) => CustomerGroup::create([
        'name' => "ERP02 Gruppe {$suffix}",
        'slug' => 'erp02-gruppe-'.strtolower($suffix),
        'color' => '#475569',
    ]));

    return [
        'source' => $groups[0],
        'others' => $groups->slice(1)->values(),
    ];
}

function applyAllManualProduct(): Product
{
    $category = ProductCategory::create([
        'name' => 'ERP02 Flaschen',
        'slug' => 'erp02-flaschen',
        'is_active' => true,
        'price_tiers_enabled' => false,
    ]);

    $product = Product::create([
        'name' => 'ERP02 Parfümflasche',
        'unit' => 'piece',
        'minimum_stock' => 0,
    ]);
    $product->categories()->attach($category->id);

    return $product->fresh();
}

function applyAllTierProduct(): Product
{
    return Product::create([
        'name' => 'ERP02 Duftöl',
        'unit' => 'gram',
        'minimum_stock' => 0,
    ]);
}

function applyAllUser(string $role = User::ROLE_SALES): User
{
    return User::factory()->create([
        'role' => $role,
        'is_active' => true,
    ]);
}

function applyAllTierPrices(Product $product, CustomerGroup $group, array $pricesByKey): array
{
    return ProductPriceTier::query()
        ->where('product_id', $product->id)
        ->where('customer_group_id', $group->id)
        ->get()
        ->mapWithKeys(fn (ProductPriceTier $tier) => [$tier->id => $pricesByKey[$tier->tier_key] ?? ''])
        ->all();
}

it('saves manual price rules only for the selected group by default', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllManualProduct();

    ManualPriceRule::create([
        'product_id' => $product->id,
        'customer_group_id' => $others[0]->id,
        'min_quantity' => 1,
        'max_quantity' => null,
        'price' => 9.5,
    ]);

    $this->actingAs(applyAllUser())
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'rules' => [
                ['min_quantity' => '1', 'max_quantity' => '', 'price' => '12,50', 'label' => ''],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Manuelle Preisregeln wurden erfolgreich gespeichert.');

    expect((float) ManualPriceRule::where('customer_group_id', $source->id)->value('price'))->toBe(12.5)
        ->and((float) ManualPriceRule::where('customer_group_id', $others[0]->id)->value('price'))->toBe(9.5)
        ->and(ManualPriceRule::where('customer_group_id', $others[1]->id)->exists())->toBeFalse();
});

it('copies manual price rules to all customer groups and replaces their old rules', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllManualProduct();
    $otherProduct = applyAllManualProduct2();

    ManualPriceRule::create([
        'product_id' => $product->id,
        'customer_group_id' => $others[0]->id,
        'min_quantity' => 1,
        'max_quantity' => 3,
        'price' => 9.5,
    ]);
    ManualPriceRule::create([
        'product_id' => $otherProduct->id,
        'customer_group_id' => $others[0]->id,
        'min_quantity' => 1,
        'max_quantity' => null,
        'price' => 4.2,
    ]);

    $groupCount = CustomerGroup::count();

    $this->actingAs(applyAllUser())
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'apply_to_all_groups' => '1',
            'rules' => [
                ['min_quantity' => '1', 'max_quantity' => '5', 'price' => '3,00', 'label' => ''],
                ['min_quantity' => '6', 'max_quantity' => '', 'price' => '2,70', 'label' => 'Karton'],
            ],
        ])
        ->assertRedirect(route('prices.index', ['product_id' => $product->id, 'customer_group_id' => 'all']))
        ->assertSessionHas('success', "Manuelle Preisregeln wurden für alle {$groupCount} Kundengruppen gespeichert.");

    foreach (CustomerGroup::all() as $group) {
        $rules = ManualPriceRule::query()
            ->where('product_id', $product->id)
            ->where('customer_group_id', $group->id)
            ->orderBy('min_quantity')
            ->get();

        expect($rules)->toHaveCount(2)
            ->and((float) $rules[0]->price)->toBe(3.0)
            ->and((float) $rules[0]->max_quantity)->toBe(5.0)
            ->and((float) $rules[1]->price)->toBe(2.7)
            ->and($rules[1]->max_quantity)->toBeNull()
            ->and($rules[1]->label)->toBe('Karton');
    }

    // Andere Produkte bleiben unberührt.
    expect((float) ManualPriceRule::where('product_id', $otherProduct->id)->value('price'))->toBe(4.2)
        ->and(ManualPriceRule::where('product_id', $otherProduct->id)->count())->toBe(1);

    $log = ActivityLog::query()
        ->where('action', 'manual_prices.updated')
        ->get();

    expect($log)->toHaveCount($groupCount)
        ->and($log->firstWhere('properties.customer_group', $others[1]->name)->properties['copied_from_group'])->toBe($source->name);
});

it('copies tier prices to all customer groups by tier key', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllTierProduct();

    expect($product->usesPriceTiers())->toBeTrue();

    $otherTier = ProductPriceTier::query()
        ->where('product_id', $product->id)
        ->where('customer_group_id', $others[0]->id)
        ->where('tier_key', '1000g')
        ->firstOrFail();
    $otherTier->update(['price' => 0.09]);

    $this->actingAs(applyAllUser(User::ROLE_MANAGER))
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'apply_to_all_groups' => '1',
            'prices' => applyAllTierPrices($product, $source, [
                '50g' => '0,15000',
                '100g' => '0,13000',
                '250g' => '',
            ]),
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Preisstaffeln wurden für alle '.CustomerGroup::count().' Kundengruppen gespeichert.');

    foreach (CustomerGroup::all() as $group) {
        $prices = ProductPriceTier::query()
            ->where('product_id', $product->id)
            ->where('customer_group_id', $group->id)
            ->pluck('price', 'tier_key');

        expect((float) $prices['50g'])->toBe(0.15)
            ->and((float) $prices['100g'])->toBe(0.13)
            ->and($prices['250g'])->toBeNull()
            // Leer = nicht verkaufbar, daher auch für andere Gruppen geleert.
            ->and($prices['1000g'])->toBeNull();
    }
});

it('keeps tier prices of other groups when apply to all is not selected', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllTierProduct();

    ProductPriceTier::query()
        ->where('product_id', $product->id)
        ->where('customer_group_id', $others[0]->id)
        ->where('tier_key', '50g')
        ->update(['price' => 0.2]);

    $this->actingAs(applyAllUser())
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'apply_to_all_groups' => '0',
            'prices' => applyAllTierPrices($product, $source, ['50g' => '0,15000']),
        ])
        ->assertSessionHas('success', 'Preisstaffeln wurden erfolgreich gespeichert.');

    $otherPrice = ProductPriceTier::query()
        ->where('product_id', $product->id)
        ->where('customer_group_id', $others[0]->id)
        ->where('tier_key', '50g')
        ->value('price');

    expect((float) $otherPrice)->toBe(0.2);
});

it('rejects tier ids of another group even when applying to all groups', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllTierProduct();

    $this->actingAs(applyAllUser())
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'apply_to_all_groups' => '1',
            'prices' => applyAllTierPrices($product, $others[0], ['50g' => '0,15000']),
        ])
        ->assertNotFound();

    expect(ProductPriceTier::query()->where('product_id', $product->id)->whereNotNull('price')->exists())->toBeFalse();
});

it('does not change any group when manual rules are invalid', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllManualProduct();

    ManualPriceRule::create([
        'product_id' => $product->id,
        'customer_group_id' => $others[0]->id,
        'min_quantity' => 1,
        'max_quantity' => null,
        'price' => 9.5,
    ]);

    $this->actingAs(applyAllUser())
        ->from(route('prices.index'))
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'apply_to_all_groups' => '1',
            'rules' => [
                ['min_quantity' => '1', 'max_quantity' => '10', 'price' => '3,00'],
                ['min_quantity' => '5', 'max_quantity' => '', 'price' => '2,00'],
            ],
        ])
        ->assertSessionHasErrors('rules');

    expect(ManualPriceRule::where('product_id', $product->id)->count())->toBe(1)
        ->and((float) ManualPriceRule::where('product_id', $product->id)->value('price'))->toBe(9.5);
});

it('validates the apply to all groups flag', function () {
    ['source' => $source] = applyAllGroupsFixture();
    $product = applyAllManualProduct();

    $this->actingAs(applyAllUser())
        ->from(route('prices.index'))
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'apply_to_all_groups' => 'alle',
            'rules' => [['min_quantity' => '1', 'price' => '3,00']],
        ])
        ->assertSessionHasErrors('apply_to_all_groups');

    expect(ManualPriceRule::where('product_id', $product->id)->exists())->toBeFalse();
});

it('forbids warehouse and crm users from applying prices to all groups', function (string $role) {
    ['source' => $source] = applyAllGroupsFixture();
    $product = applyAllManualProduct();

    $this->actingAs(applyAllUser($role))
        ->put(route('prices.update'), [
            'product_id' => $product->id,
            'customer_group_id' => $source->id,
            'apply_to_all_groups' => '1',
            'rules' => [['min_quantity' => '1', 'price' => '3,00']],
        ])
        ->assertForbidden();

    expect(ManualPriceRule::where('product_id', $product->id)->exists())->toBeFalse();
})->with([User::ROLE_WAREHOUSE, User::ROLE_CRM]);

it('offers all customer groups in the group dropdown with its CSP safe runtime', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllManualProduct();

    $this->actingAs(applyAllUser())
        ->get(route('prices.index', ['product_id' => $product->id, 'customer_group_id' => $source->id]))
        ->assertOk()
        ->assertSee('Alle Gruppen</a>', false)
        ->assertDontSee('name="apply_to_all_groups"', false)
        ->assertDontSee('js/price-apply-all-runtime.js', false);

    $this->actingAs(applyAllUser())
        ->get(route('prices.index', ['product_id' => $product->id, 'customer_group_id' => 'all']))
        ->assertOk()
        ->assertSee('name="customer_group_id" value="all"', false)
        ->assertSee('Alle Kundengruppen')
        ->assertSee('name="apply_to_all_groups" value="1"', false)
        ->assertSee('data-apply-all-groups', false)
        ->assertSee($others[1]->name)
        ->assertSee('js/price-apply-all-runtime.js', false)
        ->assertSee('(alle Kundengruppen)')
        ->assertDontSee('unterschiedliche Preise')
        ->assertDontSee('onsubmit=', false);
});

it('warns when customer groups currently have different prices', function () {
    ['source' => $source, 'others' => $others] = applyAllGroupsFixture();
    $product = applyAllTierProduct();

    ProductPriceTier::query()
        ->where('product_id', $product->id)
        ->where('customer_group_id', $others[0]->id)
        ->where('tier_key', '50g')
        ->update(['price' => 0.2]);

    $this->actingAs(applyAllUser())
        ->get(route('prices.index', ['product_id' => $product->id, 'customer_group_id' => 'all']))
        ->assertOk()
        ->assertSee('Die Gruppen haben aktuell unterschiedliche Preise');

    $manual = applyAllManualProduct();

    foreach (CustomerGroup::all() as $group) {
        ManualPriceRule::create([
            'product_id' => $manual->id,
            'customer_group_id' => $group->id,
            'min_quantity' => 1,
            'max_quantity' => null,
            'price' => 5,
        ]);
    }

    $this->actingAs(applyAllUser())
        ->get(route('prices.index', ['product_id' => $manual->id, 'customer_group_id' => 'all']))
        ->assertOk()
        ->assertDontSee('unterschiedliche Preise');
});

function applyAllManualProduct2(): Product
{
    $product = Product::create([
        'name' => 'ERP02 Zweite Flasche',
        'unit' => 'piece',
        'minimum_stock' => 0,
    ]);
    $product->categories()->attach(ProductCategory::where('slug', 'erp02-flaschen')->value('id'));

    return $product->fresh();
}
