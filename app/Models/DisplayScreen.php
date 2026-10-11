<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class DisplayScreen extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'poll_interval_seconds' => 'integer',
            'voice_enabled' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Room, $this>
     */
    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'display_screen_rooms');
    }

    /**
     * @return HasMany<QueueCall, $this>
     */
    public function queueCalls(): HasMany
    {
        return $this->hasMany(QueueCall::class);
    }

    /**
     * @return HasMany<DisplayMediaItem, $this>
     */
    public function mediaItems(): HasMany
    {
        return $this->hasMany(DisplayMediaItem::class);
    }

    public function tokenMatches(string $plainToken): bool
    {
        if ($plainToken === '') {
            return false;
        }

        return hash_equals($this->access_token_hash, hash('sha256', $plainToken));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{screen: self, plain_token: string}
     */
    public static function createWithToken(array $attributes): array
    {
        $plain = Str::random(48);

        $screen = self::query()->create([
            ...$attributes,
            'access_token_hash' => hash('sha256', $plain),
        ]);

        return ['screen' => $screen, 'plain_token' => $plain];
    }

    public function rotateToken(): string
    {
        $plain = Str::random(48);
        $this->forceFill(['access_token_hash' => hash('sha256', $plain)])->save();

        return $plain;
    }
}
