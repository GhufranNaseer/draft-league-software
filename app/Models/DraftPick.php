<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DraftPick extends Model
{
    protected $fillable = [
        'draft_round_id',
        'team_id',
        'participant_id',
        'pick_number',
        'picked_at',
    ];

    protected $casts = [
        'picked_at' => 'datetime',
    ];

    public function round()
    {
        return $this->belongsTo(DraftRound::class, 'draft_round_id');
    }

    public function getRoundNumberAttribute(): int
    {
        return (int) ($this->round?->round_number ?? $this->draft_round_id);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function participant()
    {
        return $this->belongsTo(Participant::class);
    }

    /**
     * Format category label as "RoundCategory" when matching player category,
     * or "RoundCategory/PlayerCategory" when drafted from another category.
     */
    public function getActivityCategoryLabelAttribute(): string
    {
        $roundCategory = trim((string) ($this->round?->category?->name ?? ''));
        $playerCategory = trim((string) ($this->participant?->category?->name ?? ''));

        if ($roundCategory !== '' && $playerCategory !== '') {
            if (strcasecmp($roundCategory, $playerCategory) === 0) {
                return $roundCategory;
            }

            return "{$roundCategory}/{$playerCategory}";
        }

        if ($roundCategory !== '') {
            return $roundCategory;
        }

        if ($playerCategory !== '') {
            return $playerCategory;
        }

        return 'Uncategorized';
    }
}
