<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\Concerns\BelongsToClinic;
use App\Services\TrustedDevices;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $clinic_id
 */
class User extends Authenticatable
{
    /** @var list<string> */
    public const AGENDA_COLORS = [
        '#0E7490', '#1E293B', '#7C3AED', '#BE185D', '#64748B', '#2563EB', '#A21CAF', '#15803D',
    ];

    /** @use HasFactory<UserFactory> */
    use BelongsToClinic, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone_e164',
        'title_prefix',
        'cop_number',
        'agenda_color',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'pin_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_bookable_online' => 'boolean',
            'must_change_password' => 'boolean',
            'preferences' => 'array',
            'pin_set_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isLastActiveAdmin(): bool
    {
        if (! $this->is_active || ! $this->hasRole(UserRole::Admin->value)) {
            return false;
        }

        return User::query()
            ->role(UserRole::Admin->value)
            ->where('is_active', true)
            ->whereKeyNot($this->id)
            ->doesntExist();
    }

    public function deactivate(): void
    {
        if ($this->isLastActiveAdmin()) {
            throw new DomainRuleException('Debe quedar al menos un administrador activo.', 'is_active');
        }

        $this->forceFill([
            'is_active' => false,
            'remember_token' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $this->id)->delete();

        app(TrustedDevices::class)->revokeAllForClinic((int) $this->clinic_id);
    }

    /**
     * Citas futuras para reasignar. Vacío hasta que exista la agenda.
     *
     * @return Collection<int, mixed>
     */
    public function futureAppointments(): Collection
    {
        return collect();
    }
}
