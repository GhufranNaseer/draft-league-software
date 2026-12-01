<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable = [
        'name',
        'description',
        'sort_order',
        'round_number',
        'quantity',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'round_number' => 'integer',
            'quantity' => 'integer',
        ];
    }

    /**
     * Get the configured round quantity (how many rounds this category runs).
     */
    public function getRoundQuantityAttribute(): int
    {
        return max(1, (int) ($this->round_number ?: 1));
    }

    /**
     * Get the composition label in the format: Gold – Round 1 – Pick 2
     */
    public function getCompositionAttribute(): string
    {
        $round = $this->round_number ?: ($this->sort_order ?: 1);
        $qty = $this->quantity ?: 1;

        return "{$this->name} – Round {$round} – Pick {$qty}";
    }

    public function participants()
    {
        return $this->hasMany(Participant::class);
    }
}
