<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a part's stock. "used" and "returned" rows are written by the
 * database trigger; "in" (delivery) and "adjust" rows by PartController.
 */
class StockMovement extends Model
{
    public const TYPES = ['in', 'used', 'returned', 'adjust'];

    // Only created_at (a movement is never edited).
    public const UPDATED_AT = null;

    protected $fillable = ['part_id', 'job_order_id', 'user_id', 'type', 'quantity', 'stock_after', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return ['in' => 'Stock in', 'used' => 'Used', 'returned' => 'Returned', 'adjust' => 'Adjustment'][$this->type];
    }
}
