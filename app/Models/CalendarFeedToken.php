<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CalendarFeedToken extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * Crea un token y devuelve [modelo, token en claro]. El claro no se vuelve a poder consultar.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $professional, ?User $by = null, ?string $label = null): array
    {
        $plain = Str::random(48);

        $token = self::query()->create([
            'clinic_id' => $professional->clinic_id,
            'professional_id' => $professional->id,
            'created_by' => $by?->id,
            'label' => $label !== null ? mb_substr(trim($label), 0, 80) : null,
            'token_hash' => self::hash($plain),
        ]);

        return [$token, $plain];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professional_id');
    }
}
