<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — HEIM Café workflow alignment & full BOM inventory reconciliation:
 *  1. Payments: align strictly with HEIM's verified counter payment methods (cash, ewallet, bank_transfer — no card),
 *     widen method columns to VARCHAR(20), and store payer_name for digital payment accountability.
 *  2. Refunds: add restock_ingredients flag so manager-approved refunds distinguish wasted/prepared drinks
 *     from unmade mis-punched orders whose raw ingredients return to open bar stock.
 *  3. Shift stock checks: record open-container BOM expected vs counted remaining amounts (g, ml, pcs)
 *     alongside sealed shelf unit counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments ALTER COLUMN method TYPE VARCHAR(20)');
            DB::statement('ALTER TABLE refunds ALTER COLUMN method TYPE VARCHAR(20)');
        } else {
            Schema::table('payments', fn (Blueprint $t) => $t->string('method', 20)->change());
            Schema::table('refunds', fn (Blueprint $t) => $t->string('method', 20)->change());
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('payer_name', 100)->nullable()->after('provider');
        });

        // Migrate any legacy 'online' / 'card' rows before tightening the CHECK constraint.
        DB::table('payments')->where('method', 'online')->where('provider', 'Bank transfer')->update(['method' => 'bank_transfer', 'provider' => 'BDO']);
        DB::table('payments')->whereIn('method', ['online', 'card'])->update(['method' => 'ewallet', 'provider' => 'GCash']);
        DB::table('refunds')->whereIn('method', ['online', 'card'])->update(['method' => 'ewallet']);
        DB::table('expenses')->where('payment_method', 'card')->update(['payment_method' => 'bank_transfer']);
        DB::table('expenses')->where('payment_method', 'online')->update(['payment_method' => 'ewallet']);
        DB::table('incomes')->where('payment_method', 'card')->update(['payment_method' => 'bank_transfer']);
        DB::table('incomes')->where('payment_method', 'online')->update(['payment_method' => 'ewallet']);

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash','ewallet','bank_transfer'))");

        Schema::table('refunds', function (Blueprint $table) {
            $table->boolean('restock_ingredients')->default(false)->after('reason');
        });

        Schema::table('shift_stock_checks', function (Blueprint $table) {
            $table->decimal('expected_open_amount', 10, 2)->nullable()->after('open_unit_finished');
            $table->decimal('counted_open_amount', 10, 2)->nullable()->after('expected_open_amount');
            $table->decimal('open_variance', 10, 2)->nullable()->after('counted_open_amount');
            $table->string('open_unit', 20)->nullable()->after('open_variance');
        });
    }

    public function down(): void
    {
        Schema::table('shift_stock_checks', function (Blueprint $table) {
            $table->dropColumn(['expected_open_amount', 'counted_open_amount', 'open_variance', 'open_unit']);
        });

        Schema::table('refunds', function (Blueprint $table) {
            $table->dropColumn('restock_ingredients');
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');
        DB::table('payments')->whereIn('method', ['ewallet', 'bank_transfer'])->update(['method' => 'online']);
        DB::table('refunds')->whereIn('method', ['ewallet', 'bank_transfer'])->update(['method' => 'online']);

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('payer_name');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments ALTER COLUMN method TYPE VARCHAR(10)');
            DB::statement('ALTER TABLE refunds ALTER COLUMN method TYPE VARCHAR(10)');
        }
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash','card','online'))");
    }
};
