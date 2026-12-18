<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Addon;
use App\Models\CashShift;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * All order state changes go through here so that pricing, numbering, upfront payment verification,
 * BOM raw-ingredient stock enforcement, cash-drawer linkage and audit logging are always consistent.
 */
class OrderService
{
    public function __construct(
        private RecipeResolver $recipes = new RecipeResolver,
        private InventoryService $inventory = new InventoryService,
    ) {}

    /**
     * Create and pay for an order from the POS cart.
     * Per HEIM Café workflow, payment must be completed and confirmed before entering the preparation queue.
     *
     * @param  array<int, array{variant_id:int, quantity:int, addon_ids?:int[], notes?:string}>  $cart
     * @param  array{order_type:string, customer_name?:?string, table_number?:?string, notes?:?string, discount_id?:?int, discount_id_number?:?string}  $meta
     * @param  array{method:string, amount_tendered?:?float, provider?:?string, payer_name?:?string, reference_number?:?string}  $payment
     */
    public function place(array $cart, array $meta, array $payment, ?User $cashier = null, ?Carbon $at = null): Order
    {
        $cashier ??= Auth::user();
        $at ??= now();

        if (empty($cart)) {
            throw new BusinessRuleException('The cart is empty. Add at least one item.');
        }
        if (empty($payment) || empty($payment['method'])) {
            throw new BusinessRuleException('Complete and confirm payment before placing the order.');
        }

        $shift = CashShift::current();
        if (! $shift) {
            throw new BusinessRuleException('Open the cash drawer (start a shift) before taking orders.');
        }

        return DB::transaction(function () use ($cart, $meta, $payment, $cashier, $at, $shift) {
            // Prices are always re-read from the database — the browser is never trusted.
            $variants = ProductVariant::with(['product.addons.ingredientRules.item', 'product.ingredients.item'])
                ->whereIn('id', collect($cart)->pluck('variant_id'))
                ->get()->keyBy('id');

            $lines = [];
            $subtotal = 0.0;
            $requiredByItem = [];

            foreach ($cart as $row) {
                $variant = $variants[$row['variant_id']] ?? null;
                if (! $variant || ! $variant->product || $variant->product->trashed() || ! $variant->product->is_available) {
                    throw new BusinessRuleException('One of the items is no longer available. Please remove it from the cart.');
                }

                $qty = max(1, (int) $row['quantity']);
                $allowed = $variant->product->addons->where('is_active', true)->keyBy('id');
                $addons = collect($row['addon_ids'] ?? [])->unique()
                    ->map(fn ($id) => $allowed[$id] ?? null)->filter()->values();

                $addonsTotal = round((float) $addons->sum('price'), 2);
                $lineTotal = round(((float) $variant->price + $addonsTotal) * $qty, 2);
                $subtotal += $lineTotal;

                $resolvedIngredients = $this->recipes->resolveFor($variant->product, $variant, $addons, $qty);
                foreach ($resolvedIngredients as $ing) {
                    $iid = (int) $ing['inventory_item_id'];
                    if (! isset($requiredByItem[$iid])) {
                        $requiredByItem[$iid] = ['qty' => 0.0, 'unit' => $ing['unit']];
                    }
                    $requiredByItem[$iid]['qty'] = round($requiredByItem[$iid]['qty'] + (float) $ing['quantity_used'], 2);
                }

                $lines[] = compact('variant', 'qty', 'addons', 'addonsTotal', 'lineTotal', 'resolvedIngredients')
                    + ['notes' => $row['notes'] ?? null];
            }

            // Enforce raw-ingredient & packaging availability under row locks before charging the customer.
            $this->inventory->assertAvailableForRequirements($requiredByItem, $at);

            $discount = ! empty($meta['discount_id']) ? Discount::where('is_active', true)->find($meta['discount_id']) : null;
            if (! empty($meta['discount_id']) && ! $discount) {
                throw new BusinessRuleException('That discount is no longer available. Remove it from the order and try again.');
            }
            if ($discount && $discount->requires_id && mb_strlen(trim((string) ($meta['discount_id_number'] ?? ''))) < 4) {
                throw new BusinessRuleException("Enter a valid {$discount->name} ID number (at least 4 characters).");
            }

            $totals = OrderPricing::compute($subtotal, $discount);
            [$orderNumber, $queueNumber] = $this->nextNumbers($at);

            $order = Order::create([
                'order_number' => $orderNumber,
                'queue_number' => $queueNumber,
                'user_id' => $cashier->id,
                'cash_shift_id' => $shift->id,
                'order_type' => $meta['order_type'],
                'customer_name' => $meta['customer_name'] ?? null,
                'table_number' => $meta['order_type'] === 'dine_in' ? ($meta['table_number'] ?? null) : null,
                'status' => Order::STATUS_PENDING,
                'payment_status' => 'unpaid',
                'subtotal' => $totals['subtotal'],
                'discount_id' => $discount?->id,
                'discount_name' => $discount?->name,
                'discount_id_number' => $discount ? ($meta['discount_id_number'] ?? null) : null,
                'discount_amount' => $totals['discount_amount'],
                'vatable_sales' => $totals['vatable_sales'],
                'vat_amount' => $totals['vat_amount'],
                'vat_exempt_sales' => $totals['vat_exempt_sales'],
                'total_amount' => $totals['total_amount'],
                'notes' => $meta['notes'] ?? null,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            foreach ($lines as $line) {
                $item = $order->items()->create([
                    'product_id' => $line['variant']->product_id,
                    'product_variant_id' => $line['variant']->id,
                    'product_name' => $line['variant']->product->name,
                    'variant_name' => $line['variant']->name,
                    'unit_price' => $line['variant']->price,
                    'addons_total' => $line['addonsTotal'],
                    'quantity' => $line['qty'],
                    'line_total' => $line['lineTotal'],
                    'notes' => $line['notes'],
                ]);
                foreach ($line['addons'] as $addon) {
                    /** @var Addon $addon */
                    $item->addons()->create(['addon_id' => $addon->id, 'addon_name' => $addon->name, 'price' => $addon->price]);
                }

                // Sales ↔ Inventory (BOM): snapshot exact raw ingredients & quantities used by this line.
                foreach ($line['resolvedIngredients'] as $ing) {
                    $item->ingredients()->create([
                        'inventory_item_id' => $ing['inventory_item_id'],
                        'quantity_used' => $ing['quantity_used'],
                        'unit' => $ing['unit'],
                        'created_at' => $at,
                    ]);
                }
            }

            AuditLogger::log('sales', 'order_placed',
                "Placed order {$order->order_number} (Queue #{$queueNumber}) — ".peso($order->total_amount),
                $order, null, ['total' => $order->total_amount, 'type' => $order->order_type, 'items' => count($lines)], $cashier);

            $this->recordPayment($order, $payment, $cashier, $at);

            return $order->fresh(['items.addons', 'payment']);
        });
    }

    /**
     * @param  array{method:string, amount_tendered?:?float, provider?:?string, payer_name?:?string, reference_number?:?string}  $data
     */
    public function recordPayment(Order $order, array $data, ?User $by = null, ?Carbon $at = null): Payment
    {
        $by ??= Auth::user();
        $at ??= now();

        if ($order->isPaid()) {
            throw new BusinessRuleException("Order {$order->order_number} is already paid.");
        }
        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
            throw new BusinessRuleException('A cancelled or refunded order cannot be paid.');
        }
        $shift = CashShift::current();
        if (! $shift) {
            throw new BusinessRuleException('Open the cash drawer (start a shift) before accepting payments.');
        }

        $method = (string) ($data['method'] ?? '');
        if (! array_key_exists($method, Payment::METHODS)) {
            throw new BusinessRuleException('Choose a valid payment method (Cash, E-wallet, or Bank transfer).');
        }

        $total = (float) $order->total_amount;
        $tendered = null;
        $change = 0.0;
        $provider = null;
        $payerName = null;
        $reference = null;

        if ($method === 'cash') {
            $tendered = round((float) ($data['amount_tendered'] ?? 0), 2);
            if ($tendered < $total) {
                throw new BusinessRuleException('Cash received ('.peso($tendered).') is less than the amount due ('.peso($total).').');
            }
            $change = round($tendered - $total, 2);
        } else {
            $allowedProviders = Payment::PROVIDERS[$method] ?? [];
            $provider = trim((string) ($data['provider'] ?? ''));
            if (! in_array($provider, $allowedProviders, true)) {
                throw new BusinessRuleException('Select a valid payment provider.');
            }

            $payerName = trim((string) ($data['payer_name'] ?? ''));
            if (mb_strlen($payerName) < 2) {
                throw new BusinessRuleException('Enter the sender or account holder name (at least 2 characters).');
            }

            $reference = strtoupper(trim((string) ($data['reference_number'] ?? '')));
            if (mb_strlen($reference) < 6 || ! preg_match('/^[A-Z0-9][A-Z0-9\-]{5,49}$/', $reference)) {
                throw new BusinessRuleException('Enter a valid transaction reference number (6–50 letters, numbers, or dashes).');
            }

            // Prevent duplicate reference reuse across active paid orders.
            $dup = Payment::query()
                ->whereRaw('lower(reference_number) = ?', [mb_strtolower($reference)])
                ->whereHas('order', fn ($q) => $q->where('payment_status', 'paid'))
                ->exists();
            if ($dup) {
                throw new BusinessRuleException("Reference number {$reference} has already been used on another paid order.");
            }
        }

        return DB::transaction(function () use ($order, $by, $at, $shift, $method, $total, $tendered, $change, $provider, $payerName, $reference) {
            $locked = Order::lockForUpdate()->findOrFail($order->id);
            if ($locked->isPaid() || in_array($locked->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
                throw new BusinessRuleException("Order {$order->order_number} was just updated by someone else. Refresh and check it.");
            }

            $payment = $order->payments()->create([
                'received_by' => $by->id,
                'cash_shift_id' => $shift->id,
                'method' => $method,
                'provider' => $provider,
                'payer_name' => $payerName,
                'reference_number' => $reference,
                'amount' => $total,
                'amount_tendered' => $tendered,
                'change_amount' => $change,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            $order->forceFill(['payment_status' => 'paid', 'updated_at' => $at])->save();

            // Automatically deduct raw ingredients consumed by this paid order from open bar containers.
            $this->inventory->consumeForOrder($order, $by, $at);

            AuditLogger::log('sales', 'payment_received',
                "Received {$payment->methodLabel()}".($provider ? " ({$provider})" : '').' payment of '.peso($total)." for {$order->order_number}",
                $order, null, ['method' => $method, 'provider' => $provider, 'payer_name' => $payerName, 'reference' => $reference, 'amount' => $total], $by);

            return $payment;
        });
    }

    /**
     * Single-step POS FIFO queue completion: marks an active paid order as served / completed.
     * At HEIM Café, the barista taking the order and preparing the drink share one counter tablet,
     * so orders move directly from In Queue (pending) -> Served / Completed in 1 tap.
     */
    public function complete(Order $order, ?User $by = null, ?Carbon $at = null): Order
    {
        if (! in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_READY], true)) {
            throw new BusinessRuleException('Only active orders in the queue can be marked as served.');
        }
        if (! $order->isPaid()) {
            throw new BusinessRuleException('Payment must be recorded before serving this order.');
        }
        $old = $order->status;
        $at ??= now();
        $order->forceFill([
            'status' => Order::STATUS_COMPLETED,
            'ready_at' => $order->ready_at ?? $at,
            'completed_at' => $at,
            'updated_at' => $at,
        ])->save();

        AuditLogger::log('sales', 'order_completed', "Served order {$order->order_number} (Queue #{$order->queue_number}) to customer", $order,
            ['status' => $old], ['status' => 'completed'], $by);

        return $order;
    }

    /**
     * Full refund of a paid order. Requires a manager's PIN (approver).
     * When $restockIngredients = true (order refunded before drinks were prepared), deducted BOM raw
     * ingredients are returned to open bar containers.
     */
    public function refund(Order $order, string $reason, User $approver, bool $restockIngredients = false, ?User $by = null, ?Carbon $at = null): Refund
    {
        $by ??= Auth::user();
        $at ??= now();

        if (! $approver->isManager()) {
            throw new BusinessRuleException('Refunds must be approved by a manager.');
        }
        if (! $order->canRefund()) {
            throw new BusinessRuleException('Only paid orders that have not been refunded can be refunded.');
        }
        $payment = $order->payment;
        $shift = CashShift::current();
        if ($payment?->method === 'cash' && ! $shift) {
            throw new BusinessRuleException('Open the cash drawer before giving a cash refund.');
        }

        if ((float) $order->total_amount <= 0) {
            throw new BusinessRuleException('This order was free (₱0.00), so there is nothing to refund.');
        }
        if ($payment?->method === 'cash' && (float) $order->total_amount > $shift->computeExpectedCash()) {
            throw new BusinessRuleException('Only '.peso($shift->computeExpectedCash()).' cash is in the drawer, but this refund is '
                .peso($order->total_amount).'. Record a Cash in on the Cash drawer page first, then refund.');
        }

        return DB::transaction(function () use ($order, $reason, $approver, $restockIngredients, $by, $at, $payment, $shift) {
            $locked = Order::lockForUpdate()->findOrFail($order->id);
            if (! $locked->canRefund()) {
                throw new BusinessRuleException('This order has already been refunded.');
            }
            // Served (completed) drinks were already handed to the customer and can never be restocked.
            if ($locked->status === Order::STATUS_COMPLETED) {
                $restockIngredients = false;
            }

            $refund = Refund::create([
                'order_id' => $order->id,
                'payment_id' => $payment?->id,
                'cash_shift_id' => $shift?->id,
                'processed_by' => $by->id,
                'approved_by' => $approver->id,
                'method' => $payment?->method ?? 'cash',
                'amount' => $order->total_amount,
                'reason' => $reason,
                'restock_ingredients' => $restockIngredients,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            $old = $order->status;
            $order->forceFill(['status' => Order::STATUS_REFUNDED, 'payment_status' => 'refunded', 'updated_at' => $at])->save();

            if ($restockIngredients) {
                $this->inventory->restoreForRefund($order, $by, $at);
            }

            $stockNote = $restockIngredients ? ' (raw ingredients returned to bar stock)' : ' (drink already prepared — stock kept deducted)';
            AuditLogger::log('sales', 'refund',
                'Refunded '.peso($refund->amount)." for {$order->order_number} (approved by {$approver->name}): {$reason}{$stockNote}",
                $order, ['status' => $old], ['status' => 'refunded', 'amount' => $refund->amount, 'approved_by' => $approver->name, 'reason' => $reason, 'restock_ingredients' => $restockIngredients], $by);

            return $refund;
        });
    }

    /**
     * Next order number (ORD-YYYYMMDD-0001) and daily queue number.
     */
    private function nextNumbers(Carbon $at): array
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(?)', [7301]);
        }

        $count = Order::withTrashed()
            ->whereBetween('created_at', [$at->copy()->startOfDay(), $at->copy()->endOfDay()])
            ->count();
        $seq = $count + 1;

        return ['ORD-'.$at->format('Ymd').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), $seq];
    }
}
