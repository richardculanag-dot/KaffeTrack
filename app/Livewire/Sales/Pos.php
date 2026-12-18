<?php

namespace App\Livewire\Sales;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\WithToasts;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\Discount;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Rules\DisplayName;
use App\Services\CashShiftService;
use App\Services\OrderService;
use App\Services\RecipeResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Point of Sale with Embedded FIFO Active Queue & Live BOM Stock Guard.
 *
 * The cart lives in the browser (Alpine) for instant touch responsiveness on HEIM's counter tablet.
 * Payment is required upfront before an order enters the preparation queue, and the server re-reads
 * every price and verifies raw-ingredient BOM availability under database locks.
 */
#[Title('Point of sale')]
class Pos extends Component
{
    use WithToasts;

    public function openShift(CashShiftService $service, $openingCash): void
    {
        if (! is_numeric($openingCash) || $openingCash < 0 || $openingCash > 1000000) {
            $this->toast('Enter the starting cash in the drawer (0 or more).', 'error');

            return;
        }

        if ($this->attempt(fn () => $service->open((float) $openingCash), 'Cash drawer opened. You can start taking orders.')) {
            $this->dispatch('shift-changed');
        }
    }

    /**
     * Called from the browser with the cart and upfront payment.
     * Renderless so Livewire never morphs the Alpine POS cart/modal DOM mid-checkout;
     * updated stock catalog & queue number are returned directly in the JSON payload.
     */
    #[Renderless]
    public function checkout(OrderService $orders, array $cart, array $meta, array $payment, ?string $checkoutId = null): array
    {
        $key = $checkoutId && preg_match('/^[A-Za-z0-9\-]{8,64}$/', $checkoutId) ? 'checkout:'.auth()->id().':'.$checkoutId : null;
        if ($key) {
            $done = Cache::get($key);
            if (is_int($done) && ($existing = Order::with('payment')->find($done))) {
                return $this->result($existing);
            }
            if (! Cache::add($key, 'pending', 120)) {
                return ['ok' => false, 'message' => 'This order is still being recorded. Wait a moment, then check the active POS queue before trying again.'];
            }
        }

        try {
            $isNonCash = ($payment['method'] ?? 'cash') !== 'cash';
            $data = Validator::make(compact('cart', 'meta', 'payment'), [
                'cart' => ['required', 'array', 'min:1', 'max:50'],
                'cart.*.variant_id' => ['required', 'integer'],
                'cart.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
                'cart.*.addon_ids' => ['array'],
                'cart.*.addon_ids.*' => ['integer'],
                'cart.*.notes' => ['nullable', 'string', 'max:120'],
                'meta.order_type' => ['required', Rule::in(array_keys(Order::TYPES))],
                'meta.customer_name' => ['nullable', 'string', 'max:100', new DisplayName('“Ana”')],
                'meta.table_number' => ['exclude_unless:meta.order_type,dine_in', 'nullable', 'integer', 'between:1,'.Order::tableCount()],
                'meta.notes' => ['nullable', 'string', 'max:255'],
                'meta.discount_id' => ['nullable', 'integer'],
                'meta.discount_id_number' => ['nullable', 'string', 'min:4', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\s]*$/'],
                'payment' => ['required', 'array'],
                'payment.method' => ['required', Rule::in(array_keys(Payment::METHODS))],
                'payment.amount_tendered' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
                'payment.provider' => [$isNonCash ? 'required' : 'nullable', 'string', 'max:50'],
                'payment.payer_name' => [$isNonCash ? 'required' : 'nullable', 'string', 'min:2', 'max:100'],
                'payment.reference_number' => [$isNonCash ? 'required' : 'nullable', 'string', 'min:6', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-]*$/'],
            ], [
                'cart.required' => 'The cart is empty. Add at least one item.',
                'meta.order_type.required' => 'Choose dine-in or takeout.',
                'meta.table_number.integer' => 'Choose a table from the list.',
                'meta.table_number.between' => 'Choose a table from 1 to '.Order::tableCount().'.',
                'meta.discount_id_number.min' => 'Enter a valid ID number (at least 4 characters).',
                'meta.discount_id_number.regex' => 'The ID number may only use letters, numbers, spaces and dashes.',
                'payment.payer_name.required' => 'Enter the sender or account holder name.',
                'payment.payer_name.min' => 'Sender name must be at least 2 characters.',
                'payment.reference_number.required' => 'Enter the transaction reference number.',
                'payment.reference_number.min' => 'Reference number must be at least 6 characters.',
                'payment.reference_number.regex' => 'Reference number may only contain letters, numbers, and dashes.',
            ], [
                'meta.customer_name' => 'customer name',
                'meta.discount_id_number' => 'ID number',
                'payment.payer_name' => 'sender name',
                'payment.reference_number' => 'reference number',
            ])->validate();

            $data['meta']['customer_name'] = filled($data['meta']['customer_name'] ?? null) ? DisplayName::clean($data['meta']['customer_name']) : null;

            $order = $orders->place($data['cart'], $data['meta'], $data['payment']);
        } catch (ValidationException $e) {
            $key && Cache::forget($key);

            return ['ok' => false, 'message' => collect($e->errors())->flatten()->first()];
        } catch (BusinessRuleException $e) {
            $key && Cache::forget($key);

            return ['ok' => false, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            $key && Cache::forget($key);
            throw $e;
        }

        $key && Cache::put($key, $order->id, now()->addHours(2));
        $this->dispatch('shift-changed');
        $this->dispatch('order-placed');

        return $this->result($order);
    }

    /** What the POS success screen needs (including refreshed live stock catalog). */
    private function result(Order $order): array
    {
        return [
            'ok' => true,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'queue_number' => $order->queue_number,
            'total' => (float) $order->total_amount,
            'paid' => $order->isPaid(),
            'method' => $order->payment ? $order->payment->methodLabel().($order->payment->provider ? ' ('.$order->payment->provider.')' : '') : null,
            'change' => (float) ($order->payment?->change_amount ?? 0),
            'receipt_url' => route('orders.receipt', $order),
            'catalog' => $this->buildCatalog(),
            'next_queue' => Order::withTrashed()->whereDate('created_at', today())->count() + 1,
        ];
    }

    private function buildCatalog(): Collection
    {
        $resolver = new RecipeResolver;
        $stockById = InventoryItem::with(['currentUsage', 'availableBatches'])->get()
            ->mapWithKeys(fn (InventoryItem $i) => [
                $i->id => [
                    'name' => $i->name,
                    'active' => $i->is_active,
                    'avail' => $i->is_active ? $i->totalAvailableBaseAmount() : 0.0,
                ],
            ])->all();

        $categories = Category::where('is_active', true)->orderBy('sort_order')->orderBy('name')
            ->with(['products' => fn ($q) => $q->available()->orderBy('name')->with([
                'variants',
                'addons' => fn ($a) => $a->where('is_active', true)->with('ingredientRules.item'),
                'ingredients.item',
            ])])
            ->get()
            ->filter(fn ($c) => $c->products->isNotEmpty())
            ->values();

        return $categories->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'icon' => $c->icon ?: 'coffee',
            'products' => $c->products->filter(fn ($p) => $p->variants->isNotEmpty())->map(function ($p) use ($resolver, $stockById) {
                $replaceAddons = $p->addons->filter(fn ($a) => $a->ingredientRules->contains('action', 'replace'));

                $anyBaseAvailable = false;
                $anySwapAvailable = false;
                $shortNames = [];

                $variantsPayload = $p->variants->map(function ($v) use ($p, $resolver, $stockById, $replaceAddons, &$anyBaseAvailable, &$anySwapAvailable, &$shortNames) {
                    $reqs = $resolver->resolveFor($p, $v, collect(), 1);
                    $missing = [];
                    foreach ($reqs as $r) {
                        $st = $stockById[$r['inventory_item_id']] ?? ['name' => 'Ingredient', 'avail' => 0.0];
                        if ($st['avail'] + 0.001 < $r['quantity_used']) {
                            $missing[] = $st['name'];
                        }
                    }

                    $baseOk = empty($missing);
                    $swapOk = false;
                    if (! $baseOk && $replaceAddons->isNotEmpty()) {
                        foreach ($replaceAddons as $swapAddon) {
                            $swapReqs = $resolver->resolveFor($p, $v, collect([$swapAddon]), 1);
                            $stillShort = false;
                            foreach ($swapReqs as $sr) {
                                $st = $stockById[$sr['inventory_item_id']] ?? ['avail' => 0.0];
                                if ($st['avail'] + 0.001 < $sr['quantity_used']) {
                                    $stillShort = true;
                                    break;
                                }
                            }
                            if (! $stillShort) {
                                $swapOk = true;
                                break;
                            }
                        }
                    }

                    if ($baseOk) {
                        $anyBaseAvailable = true;
                    } elseif ($swapOk) {
                        $anySwapAvailable = true;
                    }
                    $shortNames = array_merge($shortNames, $missing);

                    return [
                        'id' => $v->id,
                        'name' => $v->name,
                        'price' => (float) $v->price,
                        'out_of_stock' => ! $baseOk && ! $swapOk,
                        'needs_swap' => ! $baseOk && $swapOk,
                    ];
                })->values();

                $addonsPayload = $p->addons->map(function ($a) use ($stockById) {
                    $addonOut = false;
                    foreach ($a->ingredientRules as $r) {
                        $qty = (float) ($r->quantity_used ?: 20);
                        $st = $stockById[$r->inventory_item_id] ?? ['avail' => 0.0];
                        if ($st['avail'] + 0.001 < $qty) {
                            $addonOut = true;
                            break;
                        }
                    }

                    return [
                        'id' => $a->id,
                        'name' => $a->name,
                        'price' => (float) $a->price,
                        'out_of_stock' => $addonOut,
                    ];
                })->values();

                $shortUnique = collect($shortNames)->unique()->values();
                $productOut = ! $anyBaseAvailable && ! $anySwapAvailable;
                $stockNote = null;
                if ($productOut) {
                    $stockNote = 'Out of stock: '.$shortUnique->take(2)->join(', ');
                } elseif (! $anyBaseAvailable && $anySwapAvailable) {
                    $stockNote = $shortUnique->first().' out — choose an available milk swap';
                }

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'description' => $p->description,
                    'image' => $p->imageUrl(),
                    'out_of_stock' => $productOut,
                    'stock_note' => $stockNote,
                    'variants' => $variantsPayload,
                    'addons' => $addonsPayload,
                ];
            })->values(),
        ]);
    }

    public function render()
    {
        return view('livewire.sales.pos', [
            'catalog' => $this->buildCatalog(),
            'discounts' => Discount::where('is_active', true)->orderBy('name')->get()
                ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'label' => $d->label(), 'type' => $d->type, 'value' => (float) $d->value, 'vat_exempt' => $d->is_vat_exempt, 'requires_id' => $d->requires_id]),
            'shift' => CashShift::current(),
            'nextQueue' => Order::withTrashed()->whereDate('created_at', today())->count() + 1,
            'vat' => ['registered' => Setting::bool('vat_registered'), 'rate' => (float) Setting::get('vat_rate', 12)],
            'providers' => Payment::PROVIDERS,
        ]);
    }
}
