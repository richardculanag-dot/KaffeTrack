<?php

namespace Database\Seeders;

use App\Models\InventoryItem;
use App\Models\ItemCategory;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class InventoryMasterSeeder extends Seeder
{
    public function run(): void
    {
        Supplier::$auditingEnabled = ItemCategory::$auditingEnabled = InventoryItem::$auditingEnabled = false;

        $suppliers = collect([
            ['name' => 'Mt. Apo Coffee Roasters', 'contact_person' => 'Ramon Dizon', 'phone' => '0918 222 1001', 'email' => 'orders@mtaporoasters.ph', 'address' => 'Kidapawan City, Cotabato'],
            ['name' => 'Mindanao Dairy Co-op', 'contact_person' => 'Liza Gomez', 'phone' => '0918 222 1002', 'email' => 'sales@mindanaodairy.ph', 'address' => 'Malagos, Davao City'],
            ['name' => 'Davao Café Supply Hub', 'contact_person' => 'Kevin Tan', 'phone' => '0918 222 1003', 'email' => 'hello@cafesupplyhub.ph', 'address' => 'Bajada, Davao City'],
        ])->mapWithKeys(fn ($s) => [$s['name'] => Supplier::create($s + ['is_active' => true])]);

        $cats = collect(['Coffee & Cold Brew', 'Dairy & Alternatives', 'Syrups & Purees', 'Powders & Toppings', 'Beverages & Sodas', 'Packaging'])
            ->mapWithKeys(fn ($n) => [$n => ItemCategory::create(['name' => $n])]);

        // [name, sku, category, sealed unit label, pack_size, base_unit, reorder_level, track_expiry, supplier]
        $items = [
            // Coffee & Cold Brew (2)
            ['HEIM House Blend Beans', 'BN-HOUSE', 'Coffee & Cold Brew', 'bag (1 kg)', 1000, 'g', 3, true, 'Mt. Apo Coffee Roasters'],
            ['Cold Brew Concentrate', 'BN-CBR', 'Coffee & Cold Brew', 'bottle (1 L)', 1000, 'ml', 3, true, 'Mt. Apo Coffee Roasters'],

            // Dairy & Alternatives (5)
            ['Fresh Milk', 'DY-MILK', 'Dairy & Alternatives', 'carton (1 L)', 1000, 'ml', 8, true, 'Mindanao Dairy Co-op'],
            ['Oat Milk', 'DY-OAT', 'Dairy & Alternatives', 'carton (1 L)', 1000, 'ml', 4, true, 'Davao Café Supply Hub'],
            ['Almond Milk', 'DY-ALM', 'Dairy & Alternatives', 'carton (1 L)', 1000, 'ml', 3, true, 'Davao Café Supply Hub'],
            ['Condensed Milk', 'DY-CON', 'Dairy & Alternatives', 'can (390 g)', 390, 'g', 4, true, 'Davao Café Supply Hub'],
            ['Whipping & Cream Base', 'DY-CRM', 'Dairy & Alternatives', 'carton (1 L)', 1000, 'ml', 3, true, 'Mindanao Dairy Co-op'],

            // Syrups & Purees (13 distinct flavor items — no lumped umbrella purees)
            ['Vanilla Syrup', 'SY-VAN', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Caramel Sauce', 'SY-CAR', 'Syrups & Purees', 'bottle (1 L)', 1000, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Dark Chocolate Sauce', 'SY-CHO', 'Syrups & Purees', 'bottle (1 L)', 1000, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Hazelnut Syrup', 'SY-HAZ', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Cinnamon Syrup', 'SY-CIN', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Honey Syrup', 'SY-HON', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Strawberry Puree', 'SY-STR', 'Syrups & Purees', 'bottle (1 L)', 1000, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Lychee Syrup', 'SY-LYC', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Green Apple Syrup', 'SY-APP', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Passion Fruit Puree', 'SY-PAS', 'Syrups & Purees', 'bottle (1 L)', 1000, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Orange Citrus Syrup', 'SY-ORG', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Mixed Berry Puree', 'SY-BER', 'Syrups & Purees', 'bottle (1 L)', 1000, 'ml', 2, true, 'Davao Café Supply Hub'],
            ['Lemon Ginger Syrup', 'SY-LGF', 'Syrups & Purees', 'bottle (750 ml)', 750, 'ml', 2, true, 'Davao Café Supply Hub'],

            // Beverages & Sodas (1)
            ['Sparkling Soda Water', 'BV-SOD', 'Beverages & Sodas', 'case (12 × 330 ml)', 3960, 'ml', 2, true, 'Davao Café Supply Hub'],

            // Powders & Toppings (4 distinct items)
            ['Matcha Powder', 'PW-MAT', 'Powders & Toppings', 'pack (500 g)', 500, 'g', 2, true, 'Davao Café Supply Hub'],
            ['Hojicha Powder', 'PW-HOJ', 'Powders & Toppings', 'pack (500 g)', 500, 'g', 2, true, 'Davao Café Supply Hub'],
            ['Milo Malt Powder', 'PW-MIL', 'Powders & Toppings', 'pack (1 kg)', 1000, 'g', 2, true, 'Davao Café Supply Hub'],
            ['Crushed Cookie Crumbs', 'PW-CKC', 'Powders & Toppings', 'pack (500 g)', 500, 'g', 2, true, 'Davao Café Supply Hub'],

            // Packaging (7 complete cup, lid, bottle & straw items)
            ['8 oz Hot Cups', 'PK-CUP8', 'Packaging', 'sleeve (50 pcs)', 50, 'pcs', 4, false, 'Davao Café Supply Hub'],
            ['8 oz Hot Cup Lids', 'PK-LID8', 'Packaging', 'sleeve (50 pcs)', 50, 'pcs', 4, false, 'Davao Café Supply Hub'],
            ['12 oz Cold Cups', 'PK-CUP12', 'Packaging', 'sleeve (50 pcs)', 50, 'pcs', 5, false, 'Davao Café Supply Hub'],
            ['16 oz Cold Cups', 'PK-CUP16', 'Packaging', 'sleeve (50 pcs)', 50, 'pcs', 4, false, 'Davao Café Supply Hub'],
            ['Cold Cup Lids (12/16 oz)', 'PK-LIDC', 'Packaging', 'sleeve (50 pcs)', 50, 'pcs', 6, false, 'Davao Café Supply Hub'],
            ['250 ml Cold Brew Bottles', 'PK-BTL', 'Packaging', 'case (24 pcs)', 24, 'pcs', 2, false, 'Davao Café Supply Hub'],
            ['Paper Straws', 'PK-STR', 'Packaging', 'box (200 pcs)', 200, 'pcs', 2, false, 'Davao Café Supply Hub'],
        ];

        foreach ($items as [$name, $sku, $cat, $unit, $packSize, $baseUnit, $reorder, $expiry, $supplier]) {
            InventoryItem::create([
                'item_category_id' => $cats[$cat]->id,
                'default_supplier_id' => $suppliers[$supplier]->id,
                'name' => $name,
                'sku' => $sku,
                'unit' => $unit,
                'pack_size' => $packSize,
                'base_unit' => $baseUnit,
                'reorder_level' => $reorder,
                'track_expiry' => $expiry,
                'is_active' => true,
            ]);
        }

        Supplier::$auditingEnabled = ItemCategory::$auditingEnabled = InventoryItem::$auditingEnabled = true;
    }
}
