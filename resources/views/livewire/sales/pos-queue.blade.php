<div wire:poll.12s.visible class="border-b border-sage-200 bg-sage-50/90 px-4 py-2.5 sm:px-6">
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $orders->isNotEmpty() ? 'bg-warn-50 text-warn-700 ring-1 ring-warn-600/25' : 'bg-sage-200/70 text-sage-600' }}">
                <span class="size-1.5 rounded-full {{ $orders->isNotEmpty() ? 'animate-pulse bg-warn-600' : 'bg-sage-400' }}"></span>
                Active queue · {{ $orders->count() }}
            </span>
            @if ($orders->isEmpty())
                <span class="hidden text-xs text-sage-500 sm:inline">No drinks waiting — paid orders appear here oldest-first for 1-tap serving.</span>
            @else
                <span class="hidden text-xs text-sage-500 sm:inline">Oldest first · tap <strong>Done / Serve</strong> once handed to customer</span>
            @endif
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('orders.index') }}" wire:navigate class="text-xs font-semibold text-leaf-700 hover:underline">History &amp; refunds</a>
            @if ($orders->isNotEmpty())
                <button type="button" wire:click="$toggle('expanded')" class="rounded-lg px-2 py-1 text-xs font-semibold text-sage-600 hover:bg-sage-200/60">
                    {{ $expanded ? 'Collapse' : 'Show ('.$orders->count().')' }}
                </button>
            @endif
        </div>
    </div>

    @if ($orders->isNotEmpty() && $expanded)
        <div class="mt-2.5 flex gap-2.5 overflow-x-auto pb-1">
            @foreach ($orders as $idx => $order)
                <article wire:key="pos-q-{{ $order->id }}"
                         class="flex w-72 shrink-0 flex-col justify-between rounded-xl border {{ $idx === 0 ? 'border-crema-500/60 bg-white ring-2 ring-crema-500/15' : 'border-sage-200 bg-white' }} p-3 shadow-sm"
                         x-data="{ mins: 0, tick() { this.mins = Math.max(0, Math.floor((Date.now() - {{ $order->created_at->getTimestampMs() }}) / 60000)) } }"
                         x-init="tick(); setInterval(() => tick(), 30000)">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-baseline gap-1.5">
                                <span class="font-display text-xl font-bold leading-none text-crema-700">#{{ $order->queue_number }}</span>
                                @if ($idx === 0)
                                    <span class="rounded bg-crema-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-crema-800">Next up</span>
                                @endif
                            </div>
                            <span class="badge text-[11px]" :class="mins >= 15 ? 'badge-red' : (mins >= 8 ? 'badge-amber' : 'badge-gray')">
                                <x-icon name="clock" class="size-3" /><span x-text="mins < 1 ? 'just now' : mins + 'm'"></span>
                            </span>
                        </div>
                        <p class="mt-0.5 truncate text-xs text-sage-600">
                            {{ \App\Models\Order::TYPES[$order->order_type] }}{{ $order->table_number ? ' · Table '.$order->table_number : '' }}{{ $order->customer_name ? ' · '.$order->customer_name : '' }}
                        </p>
                        <ul class="mt-2 space-y-1 border-t border-dashed border-sage-200 pt-2 text-xs">
                            @foreach ($order->items as $item)
                                <li class="leading-snug">
                                    <span class="font-bold text-ink">{{ $item->quantity }}× {{ $item->product_name }}</span>
                                    <span class="text-sage-500">({{ $item->variant_name }})</span>
                                    @if ($item->addons->isNotEmpty())
                                        <span class="block pl-3 text-[11px] text-sage-600">+ {{ $item->addons->pluck('addon_name')->join(', ') }}</span>
                                    @endif
                                    @if ($item->notes)
                                        <span class="block pl-3 text-[11px] italic text-crema-700">“{{ $item->notes }}”</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="mt-2.5 flex items-center justify-between gap-2 border-t border-sage-100 pt-2">
                        <a href="{{ route('orders.receipt', $order) }}" target="_blank" class="btn-ghost btn-sm px-2 py-1 text-xs" title="Print 80mm receipt">
                            <x-icon name="printer" class="size-3.5" /> Receipt
                        </a>
                        <button type="button"
                                wire:click="serve({{ $order->id }})"
                                wire:loading.attr="disabled"
                                wire:target="serve({{ $order->id }})"
                                class="btn-primary btn-sm px-3 py-1.5 text-xs">
                            <x-icon name="check-circle" class="size-3.5" /> Done / Serve
                        </button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
