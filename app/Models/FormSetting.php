<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class FormSetting extends Model
{
    public const DISPLAY_TIMEZONE = 'Asia/Karachi';

    protected $fillable = [
        'expires_at',
        'message_title',
        'message_description',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function current(): self
    {
        $setting = static::query()->first();

        if ($setting) {
            return $setting;
        }

        return static::query()->create([
            'is_active' => false,
        ]);
    }

    public function isRegistrationClosed(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->is_active
            && $this->expires_at instanceof Carbon
            && $this->expires_at->lte($now);
    }

    public function showsCountdown(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->is_active
            && $this->expires_at instanceof Carbon
            && $this->expires_at->gt($now);
    }

    public function expiresAtForInput(): ?string
    {
        return $this->expires_at?->copy()->timezone(self::DISPLAY_TIMEZONE)->format('Y-m-d\TH:i');
    }

    public function remainingSeconds(?Carbon $now = null): int
    {
        if (! $this->expires_at instanceof Carbon) {
            return 0;
        }

        $now ??= now();

        return max(0, $this->expires_at->getTimestamp() - $now->getTimestamp());
    }

    public static function parseLocalExpiresAt(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        return Carbon::parse($value, self::DISPLAY_TIMEZONE)->utc();
    }
}
