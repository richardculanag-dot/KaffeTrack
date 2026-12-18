<div class="space-y-6">
    <x-page-header description="Search past transactions, inspect per-order BOM raw-ingredient deductions, reprint 80mm thermal receipts, and process manager-approved refunds. Active drink preparation runs directly in the embedded POS queue.">
        <x-slot:actions>
            <a href="{{ route('pos') }}" wire:navigate class="btn-primary">
                <x-icon name="pos" class="size-4" /> Go to POS{{ $dayStats['in_queue'] > 0 ? ' ('.$dayStats['in_queue'].' in queue)' : '' }}
            </a>
        </x-slot:actions>
    </x-page-header>

    {{-- Daily summary tiles --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="panel p-4">
            <p class="text-xs font-medium text-sage-600">Net sales ({{ \Illuminate\Support\Carbon::parse($date)->format('M j') }})</p>
            <p class="mt-1 font-display text-2xl font-semibold tabular text-leaf-800">{{ peso($dayStats['net_sales']) }}</p>
            <p class="text-xs text-sage-500">{{ number_format($dayStats['paid_count']) }} paid order(s)</p>
        </div>
        <a href="{{ route('pos') }}" wire:navigate class="panel p-4 transition hover:border-leaf-400">
            <p class="text-xs font-medium text-warn-700">Active in POS queue</p>
            <p class="mt-1 font-display text-2xl font-semibold tabular text-warn-700">{{ number_format($dayStats['in_queue']) }}</p>
            <p class="text-xs text-sage-500">Served directly on the POS screen</p>
        </a>
        <div class="panel p-4">
            <p class="text-xs font-medium text-sage-600">Served / completed</p>
            <p class="mt-1 font-display text-2xl font-semibold tabular">{{ number_format($dayStats['completed']) }}</p>
            <p class="text-xs text-sage-500">Handed to customers</p>
        </div>
        <div class="panel p-4">
            <p class="text-xs font-medium text-danger-700">Refunded</p>
            <p class="mt-1 font-display text-2xl font-semibold tabular text-danger-700">{{ number_format($dayStats['refunded_count']) }}</p>
            <p class="text-xs text-sage-500">{{ peso($dayStats['refunded_total']) }} returned</p>
        </div>
    </div>

    {{-- ─────────────── Order History ─────────────── --}}
    <section class="panel overflow-hidden">
        <div class="panel-header flex-wrap">
            <h2 class="panel-title">Transaction history</h2>
            <div class="flex flex-wrap items-center gap-2">
                <x-search-input wire:model.live.debounce.350ms="search" placeholder="Order no., queue # or customer" />
                <input type="date" wire:model.live="date" max="{{ today()->toDateString() }}" class="field w-auto py-2" aria-label="Date">
                <select wire:model.live="status" class="field w-auto py-2 pr-8" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach (\App\Models\Order::STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="relative overflow-x-auto">
            <div wire:loading.flex wire:target="search, date, status, gotoPage, nextPage, previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60"><x-spinner class="size-6 text-leaf-600" /></div>
            <table class="table">
                <thead><tr><th>Queue</th><th>Order no.</th><th>Time</th><th>Customer</th><th>Cashier</th><th>Payment</th><th>Status</th><th class="text-right">Total</th><th></th></tr></thead>
                <tbody>
                    @forelse ($history as $order)
                        <tr wire:key="h-{{ $order->id }}" class="cursor-pointer" wire:click="view({{ $order->id }})">
                            <td class="font-display text-lg font-semibold text-crema-700">#{{ $order->queue_number }}</td>
                            <td class="text-sage-600">{{ $order->order_number }}</td>
                            <td class="whitespace-nowrap">{{ $order->created_at->format('g:i A') }}</td>
                            <td>{{ $order->customer_name ?: '—' }}</td>
                            <td>{{ $order->cashier->name }}</td>
                            <td>
                                @if ($order->payment)
                                    <span>{{ $order->payment->methodLabel() }}{{ $order->payment->provider ? ' · '.$order->payment->provider : '' }}</span>
                                    @if ($order->payment->reference_number)
                                        <span class="block font-mono text-[11px] text-sage-500">{{ $order->payment->reference_number }}</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td><x-status-badge :status="$order->status" /></td>
                            <td class="text-right font-semibold tabular">{{ peso($order->total_amount) }}</td>
                            <td class="text-right"><x-icon name="chevron-right" class="size-4 text-sage-400" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-empty-state icon="orders" title="No orders found" description="Try another date or clear the filters." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($history->hasPages())
            <div class="border-t border-sage-200 px-5 py-3">{{ $history->links() }}</div>
        @endif
    </section>

    {{-- ─────────────── Order details slide-over ─────────────── --}}
    <div x-data="{ open: @entangle('viewingId').live }" x-show="open" x-cloak class="fixed inset-0 z-[60]" @keydown.escape.window="open = null" role="dialog" aria-modal="true">
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-pine-950/40" @click="open = null"></div>
        <div x-show="open" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
             x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
             class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-2xl">
            @if ($viewing)
                <div class="flex items-start justify-between border-b border-sage-200 px-6 py-4">
                    <div>
                        <p class="font-display text-3xl font-bold text-crema-700">#{{ $viewing->queue_number }}</p>
                        <p class="text-sm text-sage-500">{{ $viewing->order_number }} · {{ $viewing->created_at->format('M j, Y g:i A') }}</p>
                    </div>
                    <button type="button" class="btn-icon -mr-2" @click="open = null" aria-label="Close"><x-icon name="x" /></button>
                </div>
                <div class="flex-1 space-y-6 overflow-y-auto px-6 py-5">
                    <div class="flex flex-wrap gap-2">
                        <x-status-badge :status="$viewing->status" />
                        @if ($viewing->payment_status !== $viewing->status)
                            <x-status-badge :status="$viewing->payment_status" />
                        @endif
                        <span class="badge-gray">{{ \App\Models\Order::TYPES[$viewing->order_type] }}{{ $viewing->table_number ? ' · Table '.$viewing->table_number : '' }}</span>
                    </div>

                    <div>
                        <h3 class="mb-2 text-sm font-semibold text-sage-600">Drinks ordered</h3>
                        <ul class="divide-y divide-sage-100 rounded-xl border border-sage-200">
                            @foreach ($viewing->items as $item)
                                <li class="flex justify-between gap-3 px-4 py-3 text-sm">
                                    <div>
                                        <p class="font-semibold">{{ $item->quantity }}× {{ $item->product_name }}</p>
                                        <p class="text-sage-500">{{ $item->variant_name }} @ {{ peso($item->unit_price) }}@if ($item->addons->isNotEmpty()) · + {{ $item->addons->pluck('addon_name')->join(', ') }}@endif</p>
                                        @if ($item->notes)<p class="italic text-crema-700">“{{ $item->notes }}”</p>@endif
                                    </div>
                                    <p class="font-semibold tabular">{{ peso($item->line_total) }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    {{-- Per-order BOM raw ingredient deductions --}}
                    @if ($viewingBom->isNotEmpty())
                        <div>
                            <div class="mb-2 flex items-center justify-between">
                                <h3 class="text-sm font-semibold text-sage-600">Raw ingredients deducted (BOM)</h3>
                                @if ($viewing->refund?->restock_ingredients)
                                    <span class="badge-blue text-[11px]">Restored to bar</span>
                                @else
                                    <span class="badge-green text-[11px]">Deducted</span>
                                @endif
                            </div>
                            <ul class="divide-y divide-sage-100 rounded-xl border border-sage-200 bg-sage-50/50 text-xs">
                                @foreach ($viewingBom as $bom)
                                    <li class="flex items-center justify-between px-3.5 py-2">
                                        <span class="font-medium text-ink">{{ $bom['name'] }}</span>
                                        <span class="font-semibold tabular {{ $bom['restored'] ? 'line-through text-sage-400' : 'text-leaf-800' }}">
                                            {{ $bom['restored'] ? '' : '−' }}{{ $bom['qty'] }} {{ $bom['unit'] }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between text-sage-600"><dt>Subtotal</dt><dd class="tabular">{{ peso($viewing->subtotal) }}</dd></div>
                        @if ((float) $viewing->vat_exempt_sales > 0)<div class="flex justify-between text-sage-600"><dt>Less: VAT</dt><dd class="tabular">−{{ peso($viewing->subtotal - $viewing->vat_exempt_sales) }}</dd></div>@endif
                        @if ((float) $viewing->discount_amount > 0)<div class="flex justify-between text-leaf-700"><dt>{{ $viewing->discount_name }} discount{{ $viewing->discount_id_number ? ' (ID '.$viewing->discount_id_number.')' : '' }}</dt><dd class="tabular">−{{ peso($viewing->discount_amount) }}</dd></div>@endif
                        <div class="flex justify-between border-t border-sage-200 pt-2 font-display text-lg font-semibold"><dt>Total</dt><dd class="tabular">{{ peso($viewing->total_amount) }}</dd></div>
                    </dl>

                    <div>
                        <h3 class="mb-3 text-sm font-semibold text-sage-600">Timeline</h3>
                        @php
                            $payText = null;
                            if ($viewing->payment) {
                                $p = $viewing->payment;
                                $payText = 'Paid by '.$p->methodLabel()
                                    .($p->provider ? ' ('.$p->provider.')' : '')
                                    .($p->payer_name ? ' · '.$p->payer_name : '')
                                    .($p->reference_number ? ' · Ref '.$p->reference_number : '')
                                    .($p->method === 'cash' ? ' · change '.peso($p->change_amount) : '');
                            }
                            $events = collect([
                                ['Placed by '.$viewing->cashier->name, $viewing->created_at, 'leaf'],
                                $payText ? [$payText, $viewing->payment->created_at, 'leaf'] : null,
                                $viewing->completed_at && $viewing->status !== 'cancelled' ? ['Served to customer', $viewing->completed_at, 'leaf'] : null,
                                $viewing->refund ? [
                                    'Refunded '.peso($viewing->refund->amount).' — approved by '.$viewing->refund->approver->name.': '.$viewing->refund->reason
                                    .($viewing->refund->restock_ingredients ? ' (ingredients returned to bar)' : ' (drink prepared — stock kept deducted)'),
                                    $viewing->refund->created_at, 'danger'
                                ] : null,
                            ])->filter()->sortBy(fn ($e) => $e[1]);
                        @endphp
                        <ol class="relative space-y-4 border-l-2 border-sage-200 pl-5">
                            @foreach ($events as [$text, $at, $tone])
                                <li class="relative">
                                    <span class="absolute -left-[27px] top-1 size-3 rounded-full ring-4 ring-white {{ $tone === 'danger' ? 'bg-danger-600' : 'bg-leaf-500' }}"></span>
                                    <p class="text-sm">{{ $text }}</p>
                                    <p class="text-xs text-sage-500">{{ $at->format('M j, g:i A') }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
                <div class="flex gap-2 border-t border-sage-200 bg-sage-50/60 px-6 py-4">
                    <a href="{{ route('orders.receipt', $viewing) }}" target="_blank" class="btn-secondary flex-1"><x-icon name="printer" class="size-4" /> Receipt</a>
                    @if ($viewing->canComplete())
                        <button type="button" class="btn-primary flex-1" wire:click="complete({{ $viewing->id }})"><x-icon name="check-circle" class="size-4" /> Done / Serve</button>
                    @endif
                    @if ($viewing->canRefund())
                        <button type="button" class="btn-danger flex-1" wire:click="openRefund({{ $viewing->id }})"><x-icon name="undo" class="size-4" /> Refund</button>
                    @endif
                </div>
            @else
                <div class="p-6"><div class="skeleton h-8 w-24"></div><div class="skeleton mt-3 h-4 w-48"></div></div>
            @endif
        </div>
    </div>

    {{-- ─────────────── Manager-PIN Refund ─────────────── --}}
    <x-modal wire:model="showRefund" title="Refund order" :description="$refunding ? 'Order #'.$refunding->queue_number.' · '.peso($refunding->total_amount).' via '.($refunding->payment?->methodLabel() ?? '—') : null" icon="undo">
        <form id="refund-form" wire:submit="refund" class="space-y-4">
            <div class="flex gap-3 rounded-xl border border-warn-600/25 bg-warn-50 p-3.5 text-sm text-warn-700">
                <x-icon name="lock" class="size-5 shrink-0" />
                <p>Refunds return the full amount and require a manager's approval PIN. Both staff and approving manager are logged in the audit trail.</p>
            </div>
            <x-select label="Approving manager" name="refundManagerId" wire:model="refundManagerId" :options="$managers" required />
            <x-input label="Manager PIN" name="refundPin" type="password" inputmode="numeric" maxlength="6" autocomplete="off" wire:model="refundPin" required />

            @if ($refunding && $refunding->status === \App\Models\Order::STATUS_COMPLETED)
                <div class="rounded-xl border border-sage-200 bg-sage-50 p-3.5 text-sm">
                    <p class="font-semibold text-ink">Drink already served — raw ingredients stay deducted</p>
                    <p class="mt-0.5 text-xs text-sage-600">Because this order was already marked Done / Serve, ingredients are kept deducted as spoilage/remake and cannot be returned to stock.</p>
                </div>
            @else
                <fieldset>
                    <legend class="field-label">Raw ingredient handling <span class="text-danger-600">*</span></legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="cursor-pointer rounded-xl border-2 p-3 transition {{ $refundStockAction === 'restock' ? 'border-leaf-600 bg-leaf-50' : 'border-sage-200 hover:border-sage-300' }}">
                            <input type="radio" class="sr-only" wire:model.live="refundStockAction" value="restock">
                            <span class="block text-sm font-semibold">Not yet prepared</span>
                            <span class="block text-xs text-sage-500">Return ingredients to bar stock</span>
                        </label>
                        <label class="cursor-pointer rounded-xl border-2 p-3 transition {{ $refundStockAction === 'wasted' ? 'border-leaf-600 bg-leaf-50' : 'border-sage-200 hover:border-sage-300' }}">
                            <input type="radio" class="sr-only" wire:model.live="refundStockAction" value="wasted">
                            <span class="block text-sm font-semibold">Already started pouring</span>
                            <span class="block text-xs text-sage-500">Keep raw ingredients deducted</span>
                        </label>
                    </div>
                </fieldset>
            @endif

            <x-textarea label="Reason for refund" name="refundReason" rows="2" wire:model="refundReason" placeholder="e.g. mis-punched drink before preparation / wrong drink served" required />
        </form>
        <x-slot:footer>
            <button type="button" class="btn-secondary" @click="show = false">Keep order</button>
            <x-submit form="refund-form" target="refund" variant="danger">Approve refund</x-submit>
        </x-slot:footer>
    </x-modal>
</div>
