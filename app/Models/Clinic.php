<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Clinic extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prices_include_igv' => 'boolean',
            'igv_rate' => 'decimal:2',
            'online_booking_enabled' => 'boolean',
            'portal_enabled' => 'boolean',
            'portal_booking_auto_confirm' => 'boolean',
            'recall_auto_link' => 'boolean',
            'portal_channels' => 'array',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Clinic $clinic): void {
            $clinic->portal_channels ??= ['email', 'whatsapp'];
        });
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
