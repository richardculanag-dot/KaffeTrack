<?php

namespace App\Livewire\Sales;

use App\Livewire\Concerns\WithToasts;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OrderService;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Order History, BOM Deduction Inspector, Receipt Reprint & Manager-PIN Refunds.
 *
 * Active drink preparation happens directly inside the embedded FIFO queue on /pos
 * so HEIM's counter barista never has to switch screens during a rush.
 */
#[Title('Orders & refunds')]
class OrderQueue extends Component
{
    use WithPagination, WithToasts;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $date = '';

    // Order details slide-over
    public ?int $viewingId = null;

    // Refund (manager PIN + BOM stock disposition)
    public bool $showRefund = false;
    #[Locked]
    public ?int $refundingId = null;
    public ?int $refundManagerId = null;
    public string $refundPin = '';
    public string $refundReason = '';
    public string $refundStockAction = 'wasted'; // wasted | restock

    public function mount(): void
    {
        $this->date = $this->date ?: today()->toDateString();
    }

    public function updating($name): void
    {
        if (in_array($name, ['search', 'status', 'date'])) {
            $this->resetPage();
        }
    }

    public function complete(OrderService $service, int $id): void
    {
        $order = Order::findOrFail($id);
        if ($this->attempt(fn () => $service->complete($order), "Order #{$order->queue_number} marked served.")) {
            $this->dispatch('shift-changed');
        }
    }

    /* ── Refund (manager PIN) ─────────────────────────────── */

    public function openRefund(int $id): void
    {
        $this->resetValidation();
        $order = Order::findOrFail($id);
        if (! $order->canRefund()) {
            $this->toast('This order cannot be refunded.', 'error');

            return;
        }
        $this->refundingId = $id;
        $this->refundManagerId = auth()->user()->isManager() ? auth()->id() : User::active()->where('role', 'manager')->value('id');
        $this->refundPin = '';
        $this->refundReason = '';
        $this->refundStockAction = in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_READY], true) ? 'restock' : 'wasted';
        $this->showRefund = true;
    }

    public function refund(OrderService $service): void
    {
        $this->validate([
            'refundManagerId' => ['required', 'integer'],
            'refundPin' => ['required', 'digits_between:4,6'],
            'refundReason' => ['required', 'string', 'min:5', 'max:200'],
            'refundStockAction' => ['required', 'in:wasted,restock'],
        ], [], ['refundManagerId' => 'manager', 'refundPin' => 'PIN', 'refundReason' => 'reason']);

        $manager = User::active()->where('role', 'manager')->find($this->refundManagerId);

        $key = 'refund-pin:manager:'.(int) $this->refundManagerId;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('refundPin', 'Too many wrong PINs. Try again in a few minutes.');

            return;
        }
        if (! $manager || ! $manager->checkPin($this->refundPin)) {
            RateLimiter::hit($key, 300);
            $this->addError('refundPin', 'That PIN is not correct for the selected manager.');
            AuditLogger::log('sales', 'refund_denied', 'Refund approval failed — wrong manager PIN', Order::find($this->refundingId));

            return;
        }
        RateLimiter::clear($key);

        $order = Order::with('payment')->findOrFail($this->refundingId);
        $canRestock = in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_READY], true);
        $restock = $canRestock && $this->refundStockAction === 'restock';
        $refund = $this->attempt(fn () => $service->refund($order, trim($this->refundReason), $manager, $restock));
        if ($refund) {
            $this->showRefund = false;
            $how = $refund->method === 'cash'
                ? 'Return '.peso($refund->amount).' in cash to the customer.'
                : 'Reverse the '.$order->payment?->methodLabel().' payment of '.peso($refund->amount).' on the shop account.';
            $stockMsg = $restock ? ' Ingredients returned to bar stock.' : '';
            $this->toast("Order #{$order->queue_number} refunded. {$how}{$stockMsg}");
            $this->dispatch('shift-changed');
            $this->dispatch('stock-changed');
        }
    }

    public function view(int $id): void
    {
        $this->viewingId = $id;
    }

    public function render()
    {
        $this->date = clean_date($this->date) ?? today()->toDateString();
        $this->status = array_key_exists($this->status, Order::STATUSES) ? $this->status : '';

        $dayBase = Order::query()->whereDate('created_at', $this->date);
        $dayStats = [
            'paid_count' => (clone $dayBase)->where('payment_status', 'paid')->count(),
            'net_sales' => (float) (clone $dayBase)->where('payment_status', 'paid')->sum('total_amount'),
            'in_queue' => Order::activeQueue()->count(),
            'completed' => (clone $dayBase)->where('status', Order::STATUS_COMPLETED)->count(),
            'refunded_count' => (clone $dayBase)->where('status', Order::STATUS_REFUNDED)->count(),
            'refunded_total' => (float) (clone $dayBase)->where('status', Order::STATUS_REFUNDED)->sum('total_amount'),
        ];

        $history = Order::with(['cashier', 'payment'])
            ->when($this->date, fn ($q) => $q->whereDate('created_at', $this->date))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->search, function ($q) {
                $s = '%'.mb_strtolower(trim($this->search)).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(order_number) like ?', [$s])
                    ->orWhereRaw('lower(customer_name) like ?', [$s])
                    ->orWhereRaw('CAST(queue_number AS TEXT) like ?', [trim($this->search, '#').'%']));
            })
            ->latest()->paginate(15);

        $viewing = $this->viewingId
            ? Order::with(['items.addons', 'items.ingredients.item', 'payment.receiver', 'cashier', 'refund.approver', 'refund.processor'])->find($this->viewingId)
            : null;

        $viewingBom = collect();
        if ($viewing) {
            $viewingBom = $viewing->items->flatMap->ingredients
                ->groupBy('inventory_item_id')
                ->map(function ($rows) {
                    $first = $rows->first();
                    $qty = round((float) $rows->sum('quantity_used'), 2);
                    $unit = $first->unit ?: ($first->item?->base_unit ?? '');

                    return [
                        'name' => $first->item?->name ?? 'Ingredient',
                        'qty' => fmod($qty, 1.0) == 0.0 ? number_format($qty, 0) : number_format($qty, 2),
                        'unit' => $unit,
                        'restored' => $rows->every(fn ($r) => $r->deducted_at === null),
                    ];
                })->values();
        }

        return view('livewire.sales.order-queue', [
            'dayStats' => $dayStats,
            'history' => $history,
            'viewing' => $viewing,
            'viewingBom' => $viewingBom,
            'refunding' => $this->refundingId ? Order::with('payment')->find($this->refundingId) : null,
            'managers' => User::active()->where('role', 'manager')->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
