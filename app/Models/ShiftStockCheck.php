<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the end-of-shift stock check: for an item the shift's sales used, how many sealed units
 * the system had in storage, how many staff counted on the shelf, and what the difference was recorded as.
 */
class ShiftStockCheck extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'cash_shift_id', 'inventory_item_id', 'expected_sealed', 'counted_sealed', 'stocked_out', 'wasted', 'expired',
        'open_unit_finished', 'expected_open_amount', 'counted_open_amount', 'open_variance', 'open_unit',
        'note', 'checked_by', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'expected_sealed' => 'integer',
            'counted_sealed' => 'integer',
            'stocked_out' => 'integer',
            'wasted' => 'integer',
            'expired' => 'integer',
            'open_unit_finished' => 'boolean',
            'expected_open_amount' => 'decimal:2',
            'counted_open_amount' => 'decimal:2',
            'open_variance' => 'decimal:2',
            'checked_at' => 'datetime',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class, 'cash_shift_id')->withTrashed();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id')->withTrashed();
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by')->withTrashed();
    }

    /** Counted minus expected: negative = fewer on the shelf than recorded, positive = more. */
    public function difference(): int
    {
        return $this->counted_sealed - $this->expected_sealed;
    }

    /** Worth a manager's look: the shelf or open bar level differed from the records, or staff left a note. */
    public function needsAttention(): bool
    {
        return $this->outcome() !== 'Matched'
            || ($this->open_variance !== null && abs((float) $this->open_variance) >= 0.01)
            || filled($this->note);
    }

    /** Short description for lists and reports, e.g. "2 stocked out · 1 wasted" or "Matched". */
    public function outcome(): string
    {
        $parts = [];
        if ($this->stocked_out > 0) {
            $parts[] = $this->stocked_out.' stocked out';
        }
        if ($this->wasted > 0) {
            $parts[] = $this->wasted.' wasted';
        }
        if ($this->expired > 0) {
            $parts[] = $this->expired.' expired (written off)';
        }
        if ($this->difference() > 0) {
            $parts[] = $this->difference().' more than recorded';
        }
        if ($this->open_variance !== null && abs((float) $this->open_variance) >= 0.01) {
            $v = (float) $this->open_variance;
            $fmt = fmod(abs($v), 1.0) == 0.0 ? number_format(abs($v), 0) : number_format(abs($v), 2);
            $parts[] = 'bar '.($v > 0 ? '+' : '−').$fmt.($this->open_unit ? ' '.$this->open_unit : '');
        }

        return $parts ? implode(' · ', $parts) : 'Matched';
    }
}
