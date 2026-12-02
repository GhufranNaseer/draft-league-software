<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
    public const DEFAULT_PROFILE_PUBLIC_RELATIVE = 'images/default-player-profile.jpg';

    public const DEFAULT_PROFILE_STORAGE_PATH = 'passports/default-player-profile.jpg';

    protected $table = 'participants';

    protected $fillable = [
        'first_name',
        'last_name',
        'nick_name',
        'passport_picture',
        'id_picture',
        'skill_categories',
        'performance',
        'city',
        'address',
        'medical_info',
        'mobile',
        'emergency_contact',
        'email',
        'dob',
        'nationality',
        'league_type',
        'identity',
        'kit_size',
        'shirt_number',
        'airline',
        'arrival_date',
        'arrival_time',
        'hotel_name',
        'hotel_reservation',
        'flight_reservation',
        'checkin',
        'checkout',
        'created_by',
        'status',
        'category_id',
        'team_id',
        'drafted_at',
    ];

    protected $casts = [
        'dob' => 'date',
        'arrival_date' => 'datetime',
        'checkin' => 'date',
        'checkout' => 'date',
        'skill_categories' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'drafted_at' => 'datetime',
    ];

    // Encrypted attributes
    protected $encrypted = [
        'mobile',
        'identity',
    ];

    // Hide encrypted fields from API responses by default
    protected $hidden = [];

    /**
     * Get the mobile number (will be automatically decrypted)
     */
    public function getMobileAttribute($value)
    {
        return $value;
    }

    /**
     * Get the identity (will be automatically decrypted)
     */
    public function getIdentityAttribute($value)
    {
        return $value;
    }

    /**
     * Validate mobile format (10-15 digits)
     */
    public static function validateMobile($mobile)
    {
        return preg_match('/^\d{10,15}$/', preg_replace('/[\s\-]/', '', $mobile));
    }

    /**
     * Get the user who created this participant
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the category assigned to this participant
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the team that drafted this participant
     */
    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Computed full name used by existing views/controllers.
     */
    public function getFullNameAttribute(): string
    {
        return trim((string) $this->first_name.' '.(string) $this->last_name);
    }

    /**
     * Resolve the profile photo URL, falling back to the default player image when missing.
     */
    public function getProfilePhotoUrlAttribute(): string
    {
        $path = trim((string) ($this->passport_picture ?? ''));

        if ($path === '' || $path === 'passports/default-player-tshirt.png') {
            return asset(self::DEFAULT_PROFILE_PUBLIC_RELATIVE);
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/'));
    }

    /**
     * Build a gapless sequential 4-digit display ID map keyed by database ID.
     *
     * @return array<int, string>
     */
    public static function sequentialDisplayIdMap(): array
    {
        $map = [];
        $ids = static::query()->orderBy('id')->pluck('id');

        foreach ($ids as $index => $participantId) {
            $map[(int) $participantId] = str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
        }

        return $map;
    }
}
