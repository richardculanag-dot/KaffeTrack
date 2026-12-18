<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\AddonIngredientRule;
use App\Models\CashShift;
use App\Models\InventoryItem;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ShiftStockCheck;
use App\Models\StockMovement;
use App\Services\CashShiftService;
use App\Services\RecipeResolver;
use Illuminate\Database\Seeder;

/**
 * Links every HEIM menu drink (37 drinks) and add-on (7 add-ons) to its specific
 * standard café Bill of Materials (BOM) raw-ingredient quantities (g, ml, pcs).
 * Packaging (cups, lids, straws, 250 ml bottles) is matched automatically by RecipeResolver per variant.
 */
class SalesInventoryLinkSeeder extends Seeder
{
    private const DEMO_DAYS = 14;

    /** product code => [role => [item sku, quantity_used]] */
    private array $links = [
        // Espresso (13)
        'ESP-AME' => ['espresso' => ['BN-HOUSE', 18]],
        'ESP-LAT' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 180]],
        'ESP-SPL' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 160], 'sweetener' => ['DY-CON', 30]],
        'ESP-MOC' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 160], 'sauce' => ['SY-CHO', 30]],
        'ESP-HNM' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 160], 'sauce' => ['SY-CHO', 25], 'sweetener' => ['SY-HAZ', 20]],
        'ESP-CAR' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 160], 'sauce' => ['SY-CAR', 25]],
        'ESP-CIN' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 160], 'sweetener' => ['SY-CIN', 20]],
        'ESP-COL' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-OAT', 180], 'sweetener' => ['SY-CIN', 20]],
        'ESP-SOL' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 160], 'sauce' => ['SY-CHO', 25], 'sweetener' => ['SY-CIN', 15]],
        'ESP-HOL' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-OAT', 180], 'sweetener' => ['SY-HON', 20]],
        'ESP-SCR' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 150], 'topping' => ['DY-CRM', 40]],
        'ESP-CKL' => ['espresso' => ['BN-HOUSE', 18], 'milk' => ['DY-MILK', 160], 'topping' => ['PW-CKC', 20]],
        'ESP-ORG' => ['espresso' => ['BN-HOUSE', 18], 'base' => ['SY-ORG', 45]],

        // Cold Brew (6)
        'CBR-REG' => ['base' => ['BN-CBR', 120]],
        'CBR-LAT' => ['base' => ['BN-CBR', 100], 'milk' => ['DY-MILK', 140]],
        'CBR-SPL' => ['base' => ['BN-CBR', 100], 'milk' => ['DY-MILK', 130], 'sweetener' => ['DY-CON', 30]],
        'CBR-BSP' => ['base' => ['BN-CBR', 120], 'milk' => ['DY-MILK', 150], 'sweetener' => ['DY-CON', 35]],
        'CBR-ORG' => ['base' => ['BN-CBR', 100], 'sweetener' => ['SY-ORG', 45]],
        'CBR-LYC' => ['base' => ['BN-CBR', 100], 'sweetener' => ['SY-LYC', 25], 'sauce' => ['SY-APP', 20]],

        // Refreshers (7 — each mapped to its real flavor syrup/puree!)
        'REF-LYC' => ['base' => ['SY-LYC', 30], 'sweetener' => ['SY-APP', 25]],
        'REF-STR' => ['base' => ['SY-STR', 50]],
        'REF-PAS' => ['base' => ['SY-PAS', 50]],
        'REF-ORG' => ['base' => ['SY-ORG', 50]],
        'REF-BER' => ['base' => ['SY-BER', 45], 'other' => ['BV-SOD', 200]],
        'REF-APP' => ['base' => ['SY-APP', 45], 'other' => ['BV-SOD', 200]],
        'REF-LGF' => ['base' => ['SY-LGF', 45], 'other' => ['BV-SOD', 200]],

        // Matcha Series (5)
        'MAT-HOT' => ['base' => ['PW-MAT', 5], 'milk' => ['DY-MILK', 180]],
        'MAT-ICE' => ['base' => ['PW-MAT', 6], 'milk' => ['DY-MILK', 180]],
        'MAT-OAT' => ['base' => ['PW-MAT', 6], 'milk' => ['DY-OAT', 180]],
        'MAT-SEA' => ['base' => ['PW-MAT', 6], 'milk' => ['DY-OAT', 160], 'topping' => ['DY-CRM', 40]],
        'MAT-STR' => ['base' => ['PW-MAT', 6], 'milk' => ['DY-MILK', 150], 'sauce' => ['SY-STR', 35], 'topping' => ['DY-CRM', 30]],

        // Non-Coffee (6 — distinct Milo vs Cookie Crumbs vs Strawberry Puree vs Hojicha)
        'NCF-CHO' => ['sauce' => ['SY-CHO', 35], 'milk' => ['DY-MILK', 180]],
        'NCF-MIL' => ['base' => ['PW-MIL', 35], 'milk' => ['DY-MILK', 180]],
        'NCF-CHC' => ['sauce' => ['SY-CHO', 30], 'milk' => ['DY-MILK', 170], 'topping' => ['PW-CKC', 25]],
        'NCF-STC' => ['sauce' => ['SY-STR', 45], 'milk' => ['DY-MILK', 150], 'topping' => ['DY-CRM', 35]],
        'NCF-SCC' => ['sauce' => ['SY-STR', 45], 'milk' => ['DY-MILK', 150], 'topping' => ['PW-CKC', 25]],
        'NCF-HOJ' => ['base' => ['PW-HOJ', 6], 'milk' => ['DY-MILK', 180]],
    ];

    /** add-on name => [action, role, item sku, quantity_used|null] */
    private array $rules = [
        'Extra espresso shot' => ['add', 'extra shot', 'BN-HOUSE', 18],
        'Oat milk' => ['replace', 'milk', 'DY-OAT', null],
        'Almond milk' => ['replace', 'milk', 'DY-ALM', null],
        'Vanilla syrup' => ['add', 'vanilla', 'SY-VAN', 20],
        'Caramel drizzle' => ['add', 'caramel', 'SY-CAR', 20],
        'Whipped cream' => ['add', 'cream', 'DY-CRM', 30],
        'Sea-salt cream foam' => ['add', 'cream', 'DY-CRM', 35],
    ];

    public function run(): void
    {
        $items = InventoryItem::whereNotNull('sku')->get()->keyBy(fn ($i) => strtoupper($i->sku));

        foreach ($this->links as $code => $roles) {
            $product = Product::whereRaw('lower(code) = ?', [strtolower($code)])->first();
            foreach ($roles as $role => [$sku, $qty]) {
                if ($product && isset($items[$sku])) {
                    ProductIngredient::updateOrCreate(
                        ['product_id' => $product->id, 'role' => $role],
                        ['inventory_item_id' => $items[$sku]->id, 'quantity_used' => $qty]
                    );
                }
            }
        }

        foreach ($this->rules as $name => [$action, $role, $sku, $qty]) {
            $addon = Addon::where('name', $name)->first();
            if ($addon && isset($items[$sku])) {
                AddonIngredientRule::updateOrCreate(
                    ['addon_id' => $addon->id, 'role' => $role],
                    ['action' => $action, 'inventory_item_id' => $items[$sku]->id, 'quantity_used' => $qty]
                );
            }
        }

        $this->backfillOrderItems();
        $this->demoStockChecks();
    }

    /** Backfill BOM ingredient snapshots on the last 14 days of seeded paid orders. */
    private function backfillOrderItems(): void
    {
        $resolver = new RecipeResolver;
        $addons = Addon::withTrashed()->with('ingredientRules.item')->get()->keyBy('id');

        OrderItem::query()
            ->whereHas('order', fn ($q) => $q->where('payment_status', 'paid')->where('created_at', '>=', today()->subDays(self::DEMO_DAYS)))
            ->whereDoesntHave('ingredients')
            ->with(['product.ingredients.item', 'variant', 'addons', 'order:id,created_at'])
            ->chunkById(500, function ($lines) use ($resolver, $addons) {
                $rows = [];
                foreach ($lines as $line) {
                    if (! $line->product) {
                        continue;
                    }
                    $chosen = $line->addons->map(fn ($a) => $addons[$a->addon_id] ?? null)->filter();
                    foreach ($resolver->resolveFor($line->product, $line->variant, $chosen, (int) $line->quantity) as $ing) {
                        $rows[] = [
                            'order_item_id' => $line->id,
                            'inventory_item_id' => $ing['inventory_item_id'],
                            'quantity_used' => $ing['quantity_used'],
                            'unit' => $ing['unit'],
                            'deducted_at' => $line->order->created_at,
                            'created_at' => $line->order->created_at,
                        ];
                    }
                }
                foreach (array_chunk($rows, 500) as $chunk) {
                    \Illuminate\Support\Facades\DB::table('order_item_ingredients')->insert($chunk);
                }
            });
    }

    /** Closed demo shifts of the last 2 weeks get a stock check where the shelf matched the records. */
    private function demoStockChecks(): void
    {
        $service = app(CashShiftService::class);

        CashShift::where('status', 'closed')->where('opened_at', '>=', today()->subDays(self::DEMO_DAYS))
            ->whereDoesntHave('stockChecks')->orderBy('opened_at')->get()
            ->each(function (CashShift $shift) use ($service) {
                $at = $shift->closed_at->copy()->subMinutes(3);
                foreach ($service->itemsToCheck($shift) as $item) {
                    $balance = (int) (StockMovement::where('inventory_item_id', $item->id)->where('created_at', '<=', $at)
                        ->latest('created_at')->latest('id')->value('balance_after') ?? $item->quantity_on_hand);
                    ShiftStockCheck::create([
                        'cash_shift_id' => $shift->id,
                        'inventory_item_id' => $item->id,
                        'expected_sealed' => $balance,
                        'counted_sealed' => $balance,
                        'stocked_out' => 0,
                        'wasted' => 0,
                        'open_unit_finished' => false,
                        'checked_by' => $shift->closed_by ?? $shift->opened_by,
                        'checked_at' => $at,
                    ]);
                }
            });
    }
}
