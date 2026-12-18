<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/**
 * Resolves the Bill of Materials (BOM) for one ordered drink line:
 *   - product base ingredients with configurable quantities (g, ml, pcs)
 *   - add-on rules (replace a role like oat milk -> milk, or add extras like extra espresso shot)
 *   - cup size scaling (8 oz Hot = 0.9x milk/liquid, 12 oz Iced = 1.0x, 16 oz Iced = 1.25x, Bottled = 1.2x)
 *   - automatic cup, lid, straw, or 250 ml bottle matching based on variant name
 */
class RecipeResolver
{
    /** @var array<string, InventoryItem>|null */
    private ?array $packagingBySku = null;

    /**
     * Backward-compatible list of inventory item IDs used by a product + add-ons.
     *
     * @param  Collection<int, \App\Models\Addon>  $addons
     * @return array<int, int>
     */
    public function itemsFor(Product $product, Collection $addons): array
    {
        return array_values(array_map(
            fn (array $row) => $row['inventory_item_id'],
            $this->resolveFor($product, null, $addons, 1)
        ));
    }

    /**
     * Resolve exact raw ingredient quantities for an order line.
     *
     * @param  Collection<int, \App\Models\Addon>  $addons  with ingredientRules loaded
     * @return array<int, array{inventory_item_id:int, quantity_used:float, unit:?string}>
     */
    public function resolveFor(Product $product, ?ProductVariant $variant, Collection $addons, int $lineQty = 1): array
    {
        $product->loadMissing('ingredients.item');
        $qtyMult = max(1, $lineQty);

        // role => ['item_id' => int, 'qty' => float, 'unit' => ?string]
        $roles = [];
        foreach ($product->ingredients as $ing) {
            $perDrink = (float) ($ing->quantity_used ?: 1);
            $scale = $this->roleScale($variant?->name, (string) $ing->role);
            $roles[$ing->role] = [
                'item_id' => (int) $ing->inventory_item_id,
                'qty' => round($perDrink * $scale, 2),
                'unit' => $ing->item?->base_unit,
            ];
        }

        $extras = [];
        foreach ($addons as $addon) {
            $addon->loadMissing('ingredientRules.item');
            foreach ($addon->ingredientRules as $rule) {
                $ruleQty = $rule->quantity_used !== null ? (float) $rule->quantity_used : null;
                if ($rule->action === 'replace') {
                    // Only swap a role that actually exists on this drink (never invent milk on black coffee).
                    if (! isset($roles[$rule->role]) && $ruleQty === null) {
                        continue;
                    }
                    $baseQty = $ruleQty ?? $roles[$rule->role]['qty'];
                    $roles[$rule->role] = [
                        'item_id' => (int) $rule->inventory_item_id,
                        'qty' => round($baseQty, 2),
                        'unit' => $rule->item?->base_unit ?? ($roles[$rule->role]['unit'] ?? null),
                    ];
                } else {
                    $extras[] = [
                        'item_id' => (int) $rule->inventory_item_id,
                        'qty' => round($ruleQty ?? 1.0, 2),
                        'unit' => $rule->item?->base_unit,
                    ];
                }
            }
        }

        // Automatically attach packaging (cup, lid, straw, or bottle) based on variant size/temperature.
        if ($variant) {
            $vLower = mb_strtolower($variant->name);
            $pack = $this->packagingItems();
            $isBottle = str_contains($vLower, 'bottle');

            if ($isBottle) {
                if (! isset($roles['bottle']) && isset($pack['PK-BTL'])) {
                    $roles['bottle'] = [
                        'item_id' => (int) $pack['PK-BTL']->id,
                        'qty' => 1.0,
                        'unit' => $pack['PK-BTL']->base_unit ?? 'pcs',
                    ];
                }
            } else {
                $isHot = str_contains($vLower, '8 oz') || str_contains($vLower, 'hot');
                $is16 = str_contains($vLower, '16 oz');
                $isIced = str_contains($vLower, 'iced') || str_contains($vLower, '12 oz') || $is16;

                if (! isset($roles['cup'])) {
                    $cupSku = $is16 ? 'PK-CUP16' : ($isIced ? 'PK-CUP12' : ($isHot ? 'PK-CUP8' : null));
                    if ($cupSku && isset($pack[$cupSku])) {
                        $roles['cup'] = [
                            'item_id' => (int) $pack[$cupSku]->id,
                            'qty' => 1.0,
                            'unit' => $pack[$cupSku]->base_unit ?? 'pcs',
                        ];
                    }
                }

                if (! isset($roles['lid'])) {
                    $lidSku = $isIced ? 'PK-LIDC' : ($isHot ? 'PK-LID8' : null);
                    if ($lidSku && isset($pack[$lidSku])) {
                        $roles['lid'] = [
                            'item_id' => (int) $pack[$lidSku]->id,
                            'qty' => 1.0,
                            'unit' => $pack[$lidSku]->base_unit ?? 'pcs',
                        ];
                    }
                }

                if (! isset($roles['straw']) && $isIced && isset($pack['PK-STR'])) {
                    $roles['straw'] = [
                        'item_id' => (int) $pack['PK-STR']->id,
                        'qty' => 1.0,
                        'unit' => $pack['PK-STR']->base_unit ?? 'pcs',
                    ];
                }
            }
        }

        // Aggregate by inventory_item_id so duplicate items (e.g. beans + extra espresso shot) sum cleanly.
        $merged = [];
        foreach ([...array_values($roles), ...$extras] as $entry) {
            $id = $entry['item_id'];
            if (! isset($merged[$id])) {
                $merged[$id] = [
                    'inventory_item_id' => $id,
                    'quantity_used' => 0.0,
                    'unit' => $entry['unit'],
                ];
            }
            $merged[$id]['quantity_used'] = round($merged[$id]['quantity_used'] + ($entry['qty'] * $qtyMult), 2);
            if (! $merged[$id]['unit'] && $entry['unit']) {
                $merged[$id]['unit'] = $entry['unit'];
            }
        }

        return array_values($merged);
    }

    /**
     * Estimate the BOM Cost of Goods Sold (COGS) for 1 drink of the given variant (or default variant).
     *
     * @param  array<int, float>|null  $costPerBaseById  optional precomputed [item_id => peso per base unit]
     */
    public function estimateCost(Product $product, ?ProductVariant $variant = null, ?array $costPerBaseById = null): float
    {
        $variant ??= $product->variants->firstWhere('is_default', true) ?? $product->variants->first();
        $rows = $this->resolveFor($product, $variant, collect(), 1);
        $cost = 0.0;
        foreach ($rows as $row) {
            $id = $row['inventory_item_id'];
            if ($costPerBaseById !== null && array_key_exists($id, $costPerBaseById)) {
                $unitCost = $costPerBaseById[$id];
            } else {
                $item = InventoryItem::find($id);
                $unitCost = $item ? $item->costPerBaseUnit() : 0.0;
            }
            $cost += $row['quantity_used'] * $unitCost;
        }

        return round($cost, 2);
    }

    private function roleScale(?string $variantName, string $role): float
    {
        if (! $variantName || in_array($role, ['cup', 'lid', 'straw', 'bottle', 'espresso'], true)) {
            return 1.0;
        }
        $v = mb_strtolower($variantName);
        if (str_contains($v, '16 oz')) {
            return 1.25;
        }
        if (str_contains($v, 'bottle')) {
            return 1.2;
        }
        if (str_contains($v, '8 oz') && in_array($role, ['milk', 'other'], true)) {
            return 0.9;
        }

        return 1.0;
    }

    /** @return array<string, InventoryItem> */
    private function packagingItems(): array
    {
        if ($this->packagingBySku === null) {
            $this->packagingBySku = InventoryItem::whereIn('sku', ['PK-CUP8', 'PK-LID8', 'PK-CUP12', 'PK-CUP16', 'PK-LIDC', 'PK-BTL', 'PK-STR'])
                ->get()
                ->keyBy(fn ($i) => strtoupper((string) $i->sku))
                ->all();
        }

        return $this->packagingBySku;
    }
}
