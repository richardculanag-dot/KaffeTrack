<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Seeds HEIM Café's actual drink-only menu (37 drinks across 5 categories; zero pastries).
 * Cup convention per HEIM menu: Hot = 8 oz, Iced = 12 oz (16 oz available for non-coffee options at +₱20).
 * Add-ons are mapped per drink so Oat-milk drinks never redundantly offer "+ Oat milk" and black coffees
 * never offer milk-replacement swaps.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        Category::$auditingEnabled = Product::$auditingEnabled = Addon::$auditingEnabled = Discount::$auditingEnabled = false;

        $addons = collect([
            ['name' => 'Extra espresso shot', 'price' => 30],
            ['name' => 'Oat milk', 'price' => 35],
            ['name' => 'Almond milk', 'price' => 35],
            ['name' => 'Vanilla syrup', 'price' => 20],
            ['name' => 'Caramel drizzle', 'price' => 20],
            ['name' => 'Whipped cream', 'price' => 15],
            ['name' => 'Sea-salt cream foam', 'price' => 25],
        ])->mapWithKeys(fn ($a) => [$a['name'] => Addon::create($a + ['is_active' => true])]);

        $blackEspressoAddons = ['Extra espresso shot', 'Vanilla syrup', 'Sea-salt cream foam'];
        $dairyEspressoAddons = ['Extra espresso shot', 'Oat milk', 'Almond milk', 'Vanilla syrup', 'Caramel drizzle', 'Sea-salt cream foam'];
        $oatEspressoAddons = ['Extra espresso shot', 'Almond milk', 'Vanilla syrup', 'Caramel drizzle', 'Sea-salt cream foam'];

        $blackColdBrewAddons = ['Extra espresso shot', 'Vanilla syrup', 'Sea-salt cream foam'];
        $dairyColdBrewAddons = ['Extra espresso shot', 'Oat milk', 'Almond milk', 'Vanilla syrup', 'Sea-salt cream foam'];

        $dairyMilkAddons = ['Oat milk', 'Almond milk', 'Vanilla syrup', 'Whipped cream', 'Sea-salt cream foam'];
        $oatMilkAddons = ['Almond milk', 'Vanilla syrup', 'Whipped cream', 'Sea-salt cream foam'];

        $menu = [
            ['Espresso', 'coffee', [
                ['Americano', 'ESP-AME', 'HEIM house espresso over hot or iced water.', [['8 oz Hot', 130], ['12 oz Iced', 135]], $blackEspressoAddons],
                ['Latte', 'ESP-LAT', 'Smooth espresso paired with steamed or cold milk.', [['8 oz Hot', 140], ['12 oz Iced', 140]], $dairyEspressoAddons],
                ['Spanish Latte', 'ESP-SPL', 'HEIM bestseller: espresso with sweetened condensed milk and fresh milk.', [['8 oz Hot', 140], ['12 oz Iced', 150]], $dairyEspressoAddons],
                ['Mocha', 'ESP-MOC', 'Espresso blended with rich dark chocolate sauce and milk.', [['8 oz Hot', 140], ['12 oz Iced', 150]], $dairyEspressoAddons],
                ['Hazel Nut Mocha', 'ESP-HNM', 'Espresso with dark chocolate, roasted hazelnut syrup and milk.', [['8 oz Hot', 145], ['12 oz Iced', 155]], $dairyEspressoAddons],
                ['Caramel Latte', 'ESP-CAR', 'Espresso layered with milk and buttery caramel sauce.', [['8 oz Hot', 150], ['12 oz Iced', 160]], $dairyEspressoAddons],
                ['Cinnamon Latte', 'ESP-CIN', 'Warm spiced cinnamon syrup combined with espresso and milk.', [['8 oz Hot', 150], ['12 oz Iced', 160]], $dairyEspressoAddons],
                ['Cinnamon Oat Latte', 'ESP-COL', 'HEIM bestseller: iced cinnamon espresso crafted with creamy oat milk.', [['12 oz Iced', 180]], $oatEspressoAddons],
                ['Solace', 'ESP-SOL', 'HEIM signature iced espresso with dark chocolate and cinnamon.', [['12 oz Iced', 160]], $dairyEspressoAddons],
                ['Honey Oat Latte', 'ESP-HOL', 'Iced espresso sweetened with honey syrup over oat milk.', [['12 oz Iced', 160]], $oatEspressoAddons],
                ['Salted Cream', 'ESP-SCR', 'Iced espresso latte topped with signature sea-salt cream foam.', [['12 oz Iced', 155]], $dairyEspressoAddons],
                ['Cookie Latte', 'ESP-CKL', 'Iced espresso latte infused with cookie crumbs and cream.', [['12 oz Iced', 160]], $dairyEspressoAddons],
                ['Orange Espresso', 'ESP-ORG', 'Bright citrus orange infusion topped with fresh espresso.', [['12 oz Iced', 150]], ['Extra espresso shot']],
            ]],
            ['Cold Brew', 'snowflake', [
                ['Cold Brew', 'CBR-REG', 'Slow-steeped HEIM cold brew served over ice.', [['12 oz Iced', 135]], $blackColdBrewAddons],
                ['Cold Brew Latte', 'CBR-LAT', 'Cold brew mellowed with chilled fresh milk.', [['12 oz Iced', 140]], $dairyColdBrewAddons],
                ['Spanish Cold Brew', 'CBR-SPL', 'HEIM bestseller: cold brew sweetened with condensed milk and fresh milk.', [['12 oz Iced', 155]], $dairyColdBrewAddons],
                ['Bottled Spanish Cold Brew', 'CBR-BSP', 'Ready-to-go 250 ml bottled Spanish Cold Brew.', [['Bottled', 170]], []],
                ['Orange Cold Brew', 'CBR-ORG', 'Crisp cold brew layered with tangy orange citrus.', [['12 oz Iced', 150]], []],
                ['Lychee Apple Cold Brew', 'CBR-LYC', 'Refreshing cold brew infused with lychee and apple notes.', [['12 oz Iced', 160]], []],
            ]],
            ['Refreshers', 'cup', [
                ['Lychee Apple', 'REF-LYC', 'HEIM bestseller: chilled lychee and crisp apple refresher.', [['12 oz Iced', 130], ['16 oz Iced', 150]], []],
                ['Strawberry', 'REF-STR', 'Sweet-tart iced strawberry fruit refresher.', [['12 oz Iced', 130], ['16 oz Iced', 150]], []],
                ['Passion Fruit', 'REF-PAS', 'HEIM bestseller: tropical iced passion fruit refresher.', [['12 oz Iced', 130], ['16 oz Iced', 150]], []],
                ['Orange', 'REF-ORG', 'Bright chilled orange refresher.', [['12 oz Iced', 130], ['16 oz Iced', 150]], []],
                ['Berry Fizz', 'REF-BER', 'Sparkling mixed berry soda refresher.', [['12 oz Iced', 140], ['16 oz Iced', 160]], []],
                ['Apple Fizz', 'REF-APP', 'Crisp sparkling apple soda refresher.', [['12 oz Iced', 140], ['16 oz Iced', 160]], []],
                ['Lemon Ginger Fizz', 'REF-LGF', 'Zesty sparkling lemon and ginger refresher.', [['12 oz Iced', 140], ['16 oz Iced', 160]], []],
            ]],
            ['Matcha Series', 'leaf', [
                ['Hot Matcha Latte', 'MAT-HOT', 'Warm whisked matcha green tea with steamed fresh milk.', [['8 oz Hot', 150]], $dairyMilkAddons],
                ['Iced Matcha', 'MAT-ICE', 'Chilled whisked matcha layered over fresh milk and ice.', [['12 oz Iced', 170], ['16 oz Iced', 190]], $dairyMilkAddons],
                ['Matcha Oat Latte', 'MAT-OAT', 'HEIM bestseller: iced ceremonial matcha paired with oat milk.', [['12 oz Iced', 180], ['16 oz Iced', 200]], $oatMilkAddons],
                ['Seasalt Matcha Oat Latte', 'MAT-SEA', 'HEIM bestseller: iced matcha oat latte finished with sea-salt cream.', [['12 oz Iced', 190], ['16 oz Iced', 210]], $oatMilkAddons],
                ['Strawberry Cream Matcha', 'MAT-STR', 'Layered strawberry puree, cream milk and matcha.', [['12 oz Iced', 190], ['16 oz Iced', 210]], $dairyMilkAddons],
            ]],
            ['Non-Coffee', 'cup', [
                ['Choco', 'NCF-CHO', 'Rich dark chocolate blended with hot or cold fresh milk.', [['8 oz Hot', 140], ['12 oz Iced', 150], ['16 oz Iced', 170]], $dairyMilkAddons],
                ['Milo Dino', 'NCF-MIL', 'HEIM bestseller: iced malted chocolate milk topped with Milo crumble.', [['12 oz Iced', 150], ['16 oz Iced', 170]], $dairyMilkAddons],
                ['Chocolate Cookie', 'NCF-CHC', 'HEIM bestseller: iced chocolate milk with crushed cookie crumbs.', [['12 oz Iced', 160], ['16 oz Iced', 180]], $dairyMilkAddons],
                ['Strawberry Cream', 'NCF-STC', 'HEIM bestseller: iced strawberry puree with velvety cream milk.', [['12 oz Iced', 160], ['16 oz Iced', 180]], $dairyMilkAddons],
                ['Strawberry Cream Cookie', 'NCF-SCC', 'Iced strawberry cream layered with crushed cookie crumbs.', [['12 oz Iced', 180], ['16 oz Iced', 200]], $dairyMilkAddons],
                ['Hojicha', 'NCF-HOJ', 'Roasted Japanese green tea latte served iced (12 oz).', [['12 oz Iced', 190]], $dairyMilkAddons],
            ]],
        ];

        foreach ($menu as $sort => [$catName, $icon, $products]) {
            $category = Category::create(['name' => $catName, 'icon' => $icon, 'sort_order' => $sort, 'is_active' => true]);

            foreach ($products as [$name, $code, $desc, $variants, $addonNames]) {
                $product = Product::create([
                    'category_id' => $category->id, 'name' => $name, 'code' => $code, 'description' => $desc, 'is_available' => true,
                ]);
                foreach ($variants as $i => [$vName, $price]) {
                    $product->variants()->create(['name' => $vName, 'price' => $price, 'is_default' => $i === 0, 'sort_order' => $i]);
                }
                $product->addons()->sync($addons->only($addonNames)->pluck('id'));
            }
        }

        foreach ([
            ['name' => 'Senior Citizen', 'type' => 'percentage', 'value' => 20, 'is_vat_exempt' => true, 'requires_id' => true],
            ['name' => 'PWD', 'type' => 'percentage', 'value' => 20, 'is_vat_exempt' => true, 'requires_id' => true],
            ['name' => 'Employee', 'type' => 'percentage', 'value' => 10, 'is_vat_exempt' => false, 'requires_id' => false],
            ['name' => 'Loyalty ₱20 Off', 'type' => 'fixed', 'value' => 20, 'is_vat_exempt' => false, 'requires_id' => false],
        ] as $d) {
            Discount::create($d + ['is_active' => true]);
        }

        Category::$auditingEnabled = Product::$auditingEnabled = Addon::$auditingEnabled = Discount::$auditingEnabled = true;
    }
}
