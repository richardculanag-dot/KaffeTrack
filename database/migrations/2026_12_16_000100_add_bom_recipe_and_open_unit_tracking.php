<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Raw-Ingredient / Recipe (BOM) Tracking & Open-Container Remaining Amount.
 *
 * Upgrades KaffeTrack's Sales ↔ Inventory integration so that:
 *  1. Each inventory item defines its pack capacity (pack_size + base_unit, e.g. 1000 ml, 1000 g, 50 pcs).
 *  2. Each product ingredient and add-on rule specifies a configurable per-drink recipe quantity (quantity_used).
 *  3. Each opened bar container (item_usages) tracks its initial_amount and live remaining_amount (decremented
 *     automatically when POS orders are paid, and manually editable by baristas/managers during shift handover).
 *  4. Each order_item_ingredients row snapshots exact quantity_used, unit, and deducted_at for full auditability.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->decimal('pack_size', 10, 2)->nullable()->after('unit');
            $table->string('base_unit', 20)->nullable()->after('pack_size'); // ml | g | pcs
        });
        DB::statement('ALTER TABLE inventory_items ADD CONSTRAINT inventory_items_pack_size_check CHECK (pack_size IS NULL OR pack_size > 0)');

        Schema::table('product_ingredients', function (Blueprint $table) {
            $table->decimal('quantity_used', 8, 2)->default(1)->after('role');
        });
        DB::statement('ALTER TABLE product_ingredients ADD CONSTRAINT product_ingredients_qty_check CHECK (quantity_used > 0)');

        Schema::table('addon_ingredient_rules', function (Blueprint $table) {
            $table->decimal('quantity_used', 8, 2)->nullable()->after('inventory_item_id');
        });
        DB::statement('ALTER TABLE addon_ingredient_rules ADD CONSTRAINT addon_ingredient_rules_qty_check CHECK (quantity_used IS NULL OR quantity_used > 0)');

        Schema::table('order_item_ingredients', function (Blueprint $table) {
            $table->decimal('quantity_used', 10, 2)->default(0)->after('inventory_item_id');
            $table->string('unit', 20)->nullable()->after('quantity_used');
            $table->timestamp('deducted_at')->nullable()->after('unit');
        });
        DB::statement('ALTER TABLE order_item_ingredients ADD CONSTRAINT order_item_ingredients_qty_check CHECK (quantity_used >= 0)');

        Schema::table('item_usages', function (Blueprint $table) {
            $table->decimal('initial_amount', 10, 2)->nullable()->after('status');
            $table->decimal('remaining_amount', 10, 2)->nullable()->after('initial_amount');
            $table->string('amount_unit', 20)->nullable()->after('remaining_amount');
        });
        DB::statement('ALTER TABLE item_usages ADD CONSTRAINT item_usages_remaining_check CHECK ((initial_amount IS NULL OR initial_amount > 0) AND (remaining_amount IS NULL OR remaining_amount >= 0))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE item_usages DROP CONSTRAINT IF EXISTS item_usages_remaining_check');
        Schema::table('item_usages', fn (Blueprint $table) => $table->dropColumn(['initial_amount', 'remaining_amount', 'amount_unit']));

        DB::statement('ALTER TABLE order_item_ingredients DROP CONSTRAINT IF EXISTS order_item_ingredients_qty_check');
        Schema::table('order_item_ingredients', fn (Blueprint $table) => $table->dropColumn(['quantity_used', 'unit', 'deducted_at']));

        DB::statement('ALTER TABLE addon_ingredient_rules DROP CONSTRAINT IF EXISTS addon_ingredient_rules_qty_check');
        Schema::table('addon_ingredient_rules', fn (Blueprint $table) => $table->dropColumn('quantity_used'));

        DB::statement('ALTER TABLE product_ingredients DROP CONSTRAINT IF EXISTS product_ingredients_qty_check');
        Schema::table('product_ingredients', fn (Blueprint $table) => $table->dropColumn('quantity_used'));

        DB::statement('ALTER TABLE inventory_items DROP CONSTRAINT IF EXISTS inventory_items_pack_size_check');
        Schema::table('inventory_items', fn (Blueprint $table) => $table->dropColumn(['pack_size', 'base_unit']));
    }
};
