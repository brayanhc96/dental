<?php

use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\StaffPassword;
use Illuminate\Validation\Rule;
use App\Support\UserSessions;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $role = '';

    public string $title_prefix = '';

    public string $cop_number = '';

    public string $agenda_color = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_active = true;

    public bool $seesAllAgendas = false;

    public function mount(?User $user = null): void
    {
        abort_unless(auth()->user()?->can('users.manage'), 403);

        if (! $user instanceof User || ! $user->exists) {
            return;
        }

        $this->userId = $user->id;
        $this->name = $user->name ?? '';
        $this->email = $user->email ?? '';
        $this->role = (string) $user->roles->first()?->name;
        $this->title_prefix = $user->title_prefix ?? '';
        $this->cop_number = $user->cop_number ?? '';
        $this->agenda_color = $user->agenda_color ?? '';
        $this->is_active = $user->is_active ?? true;
        $this->seesAllAgendas = $user->hasDirectPermission('appointments.view_all');
    }

    public function save(AuditLogger $audit): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:150', Rule::unique(User::class, 'email')->ignore($this->userId)],
            'role' => ['required', Rule::in(array_column(UserRole::cases(), 'value'))],
            'title_prefix' => ['nullable', Rule::in(['', 'Dr.', 'Dra.'])],
            'cop_number' => ['exclude_unless:role,dentist', 'required', 'regex:/^\d{3,6}$/'],
            'agenda_color' => ['required', Rule::in(User::AGENDA_COLORS)],
            'password' => StaffPassword::rules($this->userId === null),
            'is_active' => ['boolean'],
            'seesAllAgendas' => ['boolean'],
        ], [
            'name.required' => 'Escribe el nombre completo (mínimo 3 letras).',
            'name.min' => 'Escribe el nombre completo (mínimo 3 letras).',
            'email.unique' => 'Ese correo ya está registrado para otro usuario.',
            'role.required' => 'Elige un rol.',
            'role.in' => 'Elige un rol.',
            'title_prefix.in' => 'Elige Dr. o Dra.',
            'cop_number.required' => 'Ingresa el número de colegiatura (COP) del odontólogo.',
            'cop_number.regex' => 'Ingresa el número de colegiatura (COP) del odontólogo.',
            'password.regex' => StaffPassword::MESSAGE,
            'password.required' => StaffPassword::MESSAGE,
        ]);

        $member = $this->userId !== null ? User::query()->findOrFail($this->userId) : new User;
        $deactivating = $member->exists && $member->is_active && ! $this->is_active;

        if ($member->exists && $member->isLastActiveAdmin() && ($this->role !== UserRole::Admin->value || $deactivating)) {
            throw new DomainRuleException('Debe quedar al menos un administrador activo.', $deactivating ? 'is_active' : 'role');
        }

        $taken = User::query()
            ->where('agenda_color', $this->agenda_color)
            ->where('is_active', true)
            ->when($member->exists, fn ($query) => $query->whereKeyNot($member->id))
            ->first();

        if ($taken !== null && ($this->is_active || ! $member->exists)) {
            throw new DomainRuleException("Ese color ya lo usa {$taken->name}. Elige otro.", 'agenda_color');
        }

        $previousRole = $member->exists ? $member->roles->first()?->name : null;
        $hadViewAll = $member->exists && $member->hasDirectPermission('appointments.view_all');

        $member->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'title_prefix' => $this->title_prefix !== '' ? $this->title_prefix : null,
            'cop_number' => $this->role === UserRole::Dentist->value ? $this->cop_number : $member->cop_number,
            'agenda_color' => $validated['agenda_color'],
        ]);

        if (! $member->exists || $this->password !== '') {
            $member->password = $this->password;
            $member->must_change_password = true;

            if ($member->exists) {
                UserSessions::revoke($member->id);
            }
        }

        if (! $deactivating) {
            $member->is_active = $member->exists ? $this->is_active : true;
        }

        $member->save();

        if ($deactivating) {
            $member->deactivate();
        }

        $member->syncRoles([$this->role]);

        if ($previousRole !== $this->role) {
            $audit->log('user.role_changed', $member, ['role' => $previousRole], ['role' => $this->role]);
        }

        $wantsViewAll = $this->role === UserRole::Dentist->value && $this->seesAllAgendas;
        if ($wantsViewAll && ! $hadViewAll) {
            $member->givePermissionTo('appointments.view_all');
            $audit->log('user.permission_changed', $member, ['appointments.view_all' => false], ['appointments.view_all' => true]);
        } elseif (! $wantsViewAll && $hadViewAll) {
            $member->revokePermissionTo('appointments.view_all');
            $audit->log('user.permission_changed', $member, ['appointments.view_all' => true], ['appointments.view_all' => false]);
        }

        $this->redirect(route('settings.team.index'), navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="$userId ? 'Editar usuario' : 'Nuevo usuario'" :back="route('settings.team.index')" />

    <form wire:submit="save" class="card space-y-4 p-5">
        <x-input name="name" label="Nombre completo" wire:model="name" required autocomplete="name" />
        <x-input name="email" label="Correo" type="email" wire:model="email" required autocomplete="off" />

        <x-select name="role" label="Rol" wire:model.live="role">
            @foreach (App\Enums\UserRole::cases() as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>

        <x-select name="title_prefix" label="Tratamiento" placeholder="Sin tratamiento" wire:model="title_prefix">
            <option value="Dr.">Dr.</option>
            <option value="Dra.">Dra.</option>
        </x-select>

        @if ($role === 'dentist')
            <x-input name="cop_number" label="Colegiatura (COP)" wire:model="cop_number" inputmode="numeric" hint="De 3 a 6 dígitos." />
            <label class="flex items-center gap-2 text-sm text-ink-2">
                <input type="checkbox" wire:model="seesAllAgendas" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
                Ve la agenda de todos
            </label>
        @endif

        <fieldset>
            <legend class="field-label">Color de agenda</legend>
            <div class="flex flex-wrap gap-2">
                @foreach (App\Models\User::AGENDA_COLORS as $hex)
                    <label class="cursor-pointer">
                        <input type="radio" name="agenda_color" value="{{ $hex }}" wire:model="agenda_color" class="peer sr-only">
                        <span class="block size-8 rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-accent" style="background: {{ $hex }}" title="{{ $hex }}"></span>
                    </label>
                @endforeach
            </div>
            <x-field-error name="agenda_color" />
        </fieldset>

        <x-input name="password" label="{{ $userId ? 'Nueva contraseña' : 'Contraseña temporal' }}" type="password" wire:model="password" autocomplete="new-password" hint="Mínimo 10 caracteres, con letras y números." />
        <x-input name="password_confirmation" label="Confirmar contraseña" type="password" wire:model="password_confirmation" autocomplete="new-password" />

        @if ($userId)
            <label class="flex items-center gap-2 text-sm text-ink-2">
                <input type="checkbox" wire:model.live="is_active" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
                Usuario activo
            </label>
            @unless ($is_active)
                <p class="text-sm text-mute">No tiene citas futuras.</p>
            @endunless
        @endif

        <button type="submit" class="btn-primary">Guardar</button>
    </form>
</div>
