<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use NormalisesName, Auditable, SoftDeletes;

    protected string $auditModule = 'inventory';

    // quantity_on_hand is deliberately NOT fillable: it only changes through InventoryService.
    protected $fillable = [
        'item_category_id', 'default_supplier_id', 'name', 'sku', 'unit', 'pack_size', 'base_unit',
        'reorder_level', 'track_expiry', 'notes', 'is_active',
    ];

    public const BASE_UNITS = ['ml' => 'Milliliters (ml)', 'g' => 'Grams (g)', 'pcs' => 'Pieces (pcs)'];

    protected function casts(): array
    {
        return [
            'quantity_on_hand' => 'integer',
            'pack_size' => 'decimal:2',
            'reorder_level' => 'integer',
            'track_expiry' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function hasPackMeasure(): bool
    {
        return $this->pack_size !== null && (float) $this->pack_size > 0 && filled($this->base_unit);
    }

    public function packLabel(): ?string
    {
        if (! $this->hasPackMeasure()) {
            return null;
        }
        $n = (float) $this->pack_size;
        $fmt = fmod($n, 1.0) == 0.0 ? number_format($n, 0) : number_format($n, 2);

        return "{$fmt} {$this->base_unit}";
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id')->withTrashed();
    }

    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'default_supplier_id')->withTrashed();
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function availableBatches(): HasMany
    {
        // FEFO: First-Expired, First-Out (batches without expiry go last, then oldest first)
        return $this->hasMany(StockBatch::class)
            ->where('quantity_remaining', '>', 0)
            ->orderByRaw('expiry_date ASC NULLS LAST')
            ->orderBy('id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(ItemUsage::class);
    }

    public function currentUsage(): HasOne
    {
        return $this->hasOne(ItemUsage::class)->where('status', ItemUsage::STATUS_IN_USE);
    }

    /** Products that use this item (Sales ↔ Inventory link). */
    public function productLinks(): HasMany
    {
        return $this->hasMany(ProductIngredient::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeLowStock(Builder $q): Builder
    {
        return $q->whereColumn('quantity_on_hand', '<=', 'reorder_level');
    }

    public function isLowStock(): bool
    {
        return $this->quantity_on_hand <= $this->reorder_level;
    }

    /** Non-expired sealed packs available in storage. */
    public function usableSealedUnits(?\Illuminate\Support\Carbon $at = null): int
    {
        $date = ($at ?? now())->toDateString();
        if ($this->relationLoaded('availableBatches')) {
            return (int) $this->availableBatches
                ->filter(fn ($b) => ! $b->expiry_date || $b->expiry_date->toDateString() >= $date)
                ->sum('quantity_remaining');
        }

        return (int) $this->availableBatches()
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $date))
            ->sum('quantity_remaining');
    }

    /** Total usable raw volume/weight/pieces combining the open bar container + non-expired sealed packs. */
    public function totalAvailableBaseAmount(?\Illuminate\Support\Carbon $at = null): float
    {
        $pack = $this->hasPackMeasure() ? (float) $this->pack_size : 1.0;
        $usage = $this->relationLoaded('currentUsage') ? $this->currentUsage : $this->currentUsage()->first();
        $open = 0.0;
        if ($usage) {
            $open = $usage->remaining_amount !== null ? max(0.0, (float) $usage->remaining_amount) : $pack;
        }

        return round($open + ($this->usableSealedUnits($at) * $pack), 2);
    }

    /** Current unit cost of 1 sealed pack (from active FEFO batch or latest batch). */
    public function latestPackCost(): float
    {
        if ($this->relationLoaded('availableBatches') && $this->availableBatches->isNotEmpty()) {
            return (float) $this->availableBatches->first()->unit_cost;
        }

        return (float) ($this->availableBatches()->value('unit_cost') ?? $this->batches()->latest('id')->value('unit_cost') ?? 0);
    }

    /** Peso cost per 1 base unit (ml, g, or pc) for BOM recipe costing. */
    public function costPerBaseUnit(): float
    {
        $pack = $this->hasPackMeasure() ? (float) $this->pack_size : 1.0;

        return $pack > 0 ? ($this->latestPackCost() / $pack) : 0.0;
    }

    /** ok | low | last_pack | out — drives the colour-coded badges in the UI. */
    public function stockStatus(): string
    {
        if ($this->quantity_on_hand <= 0) {
            $usage = $this->relationLoaded('currentUsage') ? $this->currentUsage : $this->currentUsage()->first();
            $hasOpen = $usage && ($usage->remaining_amount === null || (float) $usage->remaining_amount > 0);

            return $hasOpen ? 'last_pack' : 'out';
        }

        return $this->isLowStock() ? 'low' : 'ok';
    }
}
