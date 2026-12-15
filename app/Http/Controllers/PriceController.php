<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CustomerGroup;
use App\Models\ManualPriceRule;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Support\GermanNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PriceController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->active()
            ->with('categories')
            ->orderBy('name')
            ->get(['id', 'product_code', 'name', 'unit']);

        $groups = CustomerGroup::query()
            ->ordered()
            ->get();

        $selectedProduct = $products->firstWhere('id', (int) $request->query('product_id')) ?? $products->first();
        // ERP 02: "Alle Kundengruppen" zeigt die Werte der ersten Gruppe als Vorlage
        // und speichert sie anschliessend fuer jede Kundengruppe.
        $allGroups = $request->query('customer_group_id') === 'all' && $groups->isNotEmpty();
        $selectedGroup = $allGroups
            ? $groups->first()
            : ($groups->firstWhere('id', (int) $request->query('customer_group_id')) ?? $groups->first());
        $usesPriceTiers = $selectedProduct?->usesPriceTiers() ?? true;
        $tiers = collect();
        $manualRules = collect();
        $groupsDiffer = false;

        if ($selectedProduct && $selectedGroup) {
            if ($usesPriceTiers) {
                ProductPriceTier::ensureForProduct($selectedProduct);

                $tiers = ProductPriceTier::query()
                    ->where('product_id', $selectedProduct->id)
                    ->where('customer_group_id', $selectedGroup->id)
                    ->orderBy('min_grams')
                    ->orderBy('max_grams')
                    ->orderBy('id')
                    ->get();

                if ($allGroups) {
                    $groupsDiffer = ProductPriceTier::query()
                        ->where('product_id', $selectedProduct->id)
                        ->get(['customer_group_id', 'tier_key', 'price'])
                        ->groupBy('tier_key')
                        ->contains(fn (Collection $rows) => $rows
                            ->map(fn (ProductPriceTier $row) => $row->price === null ? null : (string) $row->price)
                            ->unique()
                            ->count() > 1);
                }
            } else {
                $manualRules = ManualPriceRule::query()
                    ->where('product_id', $selectedProduct->id)
                    ->where('customer_group_id', $selectedGroup->id)
                    ->orderBy('min_quantity')
                    ->orderByRaw('CASE WHEN max_quantity IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('max_quantity')
                    ->orderBy('id')
                    ->get();

                if ($allGroups) {
                    $groupsDiffer = ManualPriceRule::query()
                        ->where('product_id', $selectedProduct->id)
                        ->orderBy('min_quantity')
                        ->get(['customer_group_id', 'min_quantity', 'max_quantity', 'price', 'label'])
                        ->groupBy('customer_group_id')
                        ->map(fn (Collection $rules) => $rules
                            ->map(fn (ManualPriceRule $rule) => implode('|', [$rule->min_quantity, $rule->max_quantity, $rule->price, $rule->label]))
                            ->implode(';'))
                        ->pipe(fn (Collection $signatures) => $signatures->count() !== $groups->count()
                            ? $signatures->isNotEmpty()
                            : $signatures->unique()->count() > 1);
                }
            }
        }

        return view('pages.prices.index', [
            'products' => $products,
            'groups' => $groups,
            'selectedProduct' => $selectedProduct,
            'selectedGroup' => $selectedGroup,
            'allGroups' => $allGroups,
            'groupsDiffer' => $groupsDiffer,
            'usesPriceTiers' => $usesPriceTiers,
            'tiers' => $tiers,
            'manualRules' => $manualRules,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $selection = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'customer_group_id' => ['required', 'integer', 'exists:customer_groups,id'],
            'apply_to_all_groups' => ['sometimes', 'boolean'],
        ]);

        $product = Product::query()->active()->with('categories')->findOrFail($selection['product_id']);
        $group = CustomerGroup::findOrFail($selection['customer_group_id']);

        // ERP 02: Dieselben Preise auf Wunsch fuer alle Kundengruppen speichern.
        // Ohne Auswahl bleibt es beim bisherigen Verhalten (nur ausgewaehlte Gruppe).
        $targetGroups = ! empty($selection['apply_to_all_groups'])
            ? CustomerGroup::query()->ordered()->get()
            : collect([$group]);

        if ($product->usesPriceTiers()) {
            return $this->updateTierPrices($request, $product, $group, $targetGroups);
        }

        return $this->updateManualRules($request, $product, $group, $targetGroups);
    }

    private function successMessage(string $subject, Collection $targetGroups): string
    {
        return $targetGroups->count() > 1
            ? "{$subject} wurden für alle {$targetGroups->count()} Kundengruppen gespeichert."
            : "{$subject} wurden erfolgreich gespeichert.";
    }

    private function updateTierPrices(Request $request, Product $product, CustomerGroup $group, Collection $targetGroups): RedirectResponse
    {
        // Textfelder zeigen die Preise immer mit deutschem Komma und exakt
        // fuenf Nachkommastellen. Die Validierung erhaelt Dezimalpunkte.
        $prices = $request->input('prices', []);
        if (is_array($prices)) {
            foreach ($prices as $tierId => $price) {
                if (is_string($price)) {
                    $prices[$tierId] = trim($price) === '' ? null : GermanNumber::parse($price);
                }
            }
            $request->merge(['prices' => $prices]);
        }

        $data = $request->validate([
            'prices' => ['required', 'array'],
            'prices.*' => ['nullable', 'numeric', 'decimal:0,5', 'gt:0', 'max:999999999'],
        ]);

        ProductPriceTier::ensureForProduct($product);

        // Die uebermittelten IDs muessen zur ausgewaehlten Gruppe gehoeren.
        // Fuer weitere Gruppen wird ueber den technischen Staffel-Schluessel zugeordnet.
        $pricesByTierKey = [];

        foreach ($data['prices'] as $tierId => $price) {
            $tier = ProductPriceTier::query()
                ->where('id', $tierId)
                ->where('product_id', $product->id)
                ->where('customer_group_id', $group->id)
                ->firstOrFail();

            $pricesByTierKey[$tier->tier_key] = $price === null || $price === '' ? null : round((float) $price, 5);
        }

        DB::transaction(function () use ($product, $targetGroups, $pricesByTierKey, $group): void {
            foreach ($targetGroups as $targetGroup) {
                $tiers = ProductPriceTier::query()
                    ->where('product_id', $product->id)
                    ->where('customer_group_id', $targetGroup->id)
                    ->whereIn('tier_key', array_keys($pricesByTierKey))
                    ->lockForUpdate()
                    ->get();

                foreach ($tiers as $tier) {
                    $oldPrice = $tier->price === null ? null : (float) $tier->price;
                    $newPrice = $pricesByTierKey[$tier->tier_key];

                    if ($oldPrice === $newPrice) {
                        continue;
                    }

                    $tier->update([
                        'price' => $newPrice,
                    ]);

                    ActivityLog::record('price.updated', $tier, [
                        'product_code' => $product->product_code,
                        'product_name' => $product->name,
                        'customer_group' => $targetGroup->name,
                        'tier' => $tier->tier_label,
                        'old_price' => $oldPrice,
                        'new_price' => $newPrice,
                        'copied_from_group' => $targetGroup->is($group) ? null : $group->name,
                    ]);
                }
            }
        });

        return redirect()
            ->route('prices.index', [
                'product_id' => $product->id,
                'customer_group_id' => $targetGroups->count() > 1 ? 'all' : $group->id,
            ])
            ->with('success', $this->successMessage('Preisstaffeln', $targetGroups));
    }

    private function updateManualRules(Request $request, Product $product, CustomerGroup $group, Collection $targetGroups): RedirectResponse
    {
        $rules = collect($request->input('rules', []))
            ->filter(fn ($rule) => is_array($rule))
            ->filter(fn (array $rule) =>
                filled($rule['min_quantity'] ?? null)
                || filled($rule['max_quantity'] ?? null)
                || filled($rule['price'] ?? null)
                || filled($rule['label'] ?? null)
            )
            ->map(function (array $rule): array {
                if (isset($rule['price']) && is_string($rule['price'])) {
                    $rule['price'] = trim($rule['price']) === '' ? null : GermanNumber::parse($rule['price']);
                }

                return $rule;
            })
            ->values()
            ->all();

        $request->merge(['rules' => $rules]);

        $data = $request->validate([
            'rules' => ['required', 'array', 'min:1', 'max:100'],
            'rules.*.min_quantity' => ['required', 'numeric', 'min:0.001', 'max:999999999.999'],
            'rules.*.max_quantity' => ['nullable', 'numeric', 'gte:rules.*.min_quantity', 'max:999999999.999'],
            'rules.*.price' => ['nullable', 'numeric', 'decimal:0,5', 'gt:0', 'max:999999999'],
            'rules.*.label' => ['nullable', 'string', 'max:100'],
        ], [
            'rules.required' => 'Bitte mindestens eine Preisregel anlegen.',
            'rules.min' => 'Bitte mindestens eine Preisregel anlegen.',
            'rules.*.min_quantity.required' => 'Für jede Regel ist eine Mindestmenge erforderlich.',
            'rules.*.max_quantity.gte' => 'Die Bis-Menge darf nicht kleiner als die Von-Menge sein.',
        ]);

        $normalizedRules = collect($data['rules'])
            ->map(fn (array $rule) => [
                'min_quantity' => round((float) $rule['min_quantity'], 3),
                'max_quantity' => filled($rule['max_quantity'] ?? null)
                    ? round((float) $rule['max_quantity'], 3)
                    : null,
                'price' => filled($rule['price'] ?? null) ? round((float) $rule['price'], 5) : null,
                'label' => filled($rule['label'] ?? null) ? trim((string) $rule['label']) : null,
            ])
            ->sortBy('min_quantity')
            ->values();

        $previousMax = null;
        $previousWasOpenEnded = false;

        foreach ($normalizedRules as $index => $rule) {
            if ($previousWasOpenEnded || ($previousMax !== null && $rule['min_quantity'] <= $previousMax)) {
                throw ValidationException::withMessages([
                    'rules' => 'Die Mengenbereiche dürfen sich nicht überschneiden. Bitte die Von-/Bis-Mengen prüfen.',
                ]);
            }

            $previousMax = $rule['max_quantity'];
            $previousWasOpenEnded = $rule['max_quantity'] === null;
        }

        DB::transaction(function () use ($product, $group, $targetGroups, $normalizedRules): void {
            foreach ($targetGroups as $targetGroup) {
                ManualPriceRule::query()
                    ->where('product_id', $product->id)
                    ->where('customer_group_id', $targetGroup->id)
                    ->delete();

                foreach ($normalizedRules as $rule) {
                    ManualPriceRule::query()->create([
                        'product_id' => $product->id,
                        'customer_group_id' => $targetGroup->id,
                        ...$rule,
                    ]);
                }

                ActivityLog::record('manual_prices.updated', $product, [
                    'product_code' => $product->product_code,
                    'product_name' => $product->name,
                    'customer_group' => $targetGroup->name,
                    'rules_count' => $normalizedRules->count(),
                    'copied_from_group' => $targetGroup->is($group) ? null : $group->name,
                ]);
            }
        });

        return redirect()
            ->route('prices.index', [
                'product_id' => $product->id,
                'customer_group_id' => $targetGroups->count() > 1 ? 'all' : $group->id,
            ])
            ->with('success', $this->successMessage('Manuelle Preisregeln', $targetGroups));
    }
}
