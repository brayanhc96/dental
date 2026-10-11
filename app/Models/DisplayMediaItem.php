<?php

namespace App\Models;

use App\Enums\DisplayMediaKind;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property DisplayMediaKind $kind
 */
class DisplayMediaItem extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DisplayMediaKind::class,
            'sort_order' => 'integer',
            'duration_seconds' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<DisplayScreen, $this>
     */
    public function displayScreen(): BelongsTo
    {
        return $this->belongsTo(DisplayScreen::class);
    }

    public function playbackUrl(): ?string
    {
        return match ($this->kind) {
            DisplayMediaKind::Image, DisplayMediaKind::Video => $this->path
                ? asset('storage/'.$this->path)
                : null,
            DisplayMediaKind::Youtube => $this->youtubeEmbedUrl(),
            DisplayMediaKind::Embed => $this->embedUrl(),
        };
    }

    public function embedUrl(): ?string
    {
        $url = trim((string) $this->external_url);

        return $url !== '' ? $url : null;
    }

    public function carouselSeconds(): int
    {
        return max(5, (int) ($this->duration_seconds ?? 12));
    }

    public function youtubeEmbedUrl(): ?string
    {
        if (blank($this->external_url)) {
            return null;
        }

        $id = null;
        if (preg_match('/(?:youtu\.be\/|v=)([A-Za-z0-9_-]{11})/', (string) $this->external_url, $matches)) {
            $id = $matches[1];
        }

        if ($id === null) {
            return null;
        }

        return 'https://www.youtube-nocookie.com/embed/'.$id.'?autoplay=1&mute=1&controls=0&rel=0';
    }
}
