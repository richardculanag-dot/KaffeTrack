<?php

namespace App\Livewire\Sales;

use App\Livewire\Concerns\WithToasts;
use App\Models\Order;
use App\Services\OrderService;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Embedded POS FIFO Active Queue.
 *
 * Designed specifically for HEIM Café's single-counter workflow where the same barista/cashier
 * takes the order and prepares the drink on one tablet. Displays active paid orders oldest-first (FIFO)
 * directly inside /pos with a single 1-tap "Done / Serve" completion button.
 */
class PosQueue extends Component
{
    use WithToasts;

    public bool $expanded = true;

    #[On('order-placed')]
    #[On('shift-changed')]
    public function refreshQueue(): void
    {
        // Triggers isolated re-render without disturbing the POS Alpine cart.
    }

    public function serve(OrderService $service, int $id): void
    {
        $order = Order::findOrFail($id);
        $done = $this->attempt(
            fn () => $service->complete($order),
            "Order #{$order->queue_number} served and completed."
        );

        if ($done) {
            $this->dispatch('shift-changed');
        }
    }

    public function render()
    {
        $orders = Order::with(['items.addons', 'payment'])
            ->activeQueue()
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('livewire.sales.pos-queue', [
            'orders' => $orders,
        ]);
    }
}
