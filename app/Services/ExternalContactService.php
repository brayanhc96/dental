<?php

namespace App\Services;

use App\Enums\ExternalContactType;
use App\Exceptions\DomainRuleException;
use App\Models\ExternalContact;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ExternalContactService
{
    /**
     * @param  array{name: string, contact_type?: string, phone?: ?string, email?: ?string, address?: ?string, notes?: ?string, is_active?: bool}  $data
     */
    public function create(array $data, User $actor): ExternalContact
    {
        $this->authorizeManage($actor);

        $name = trim($data['name']);
        if ($name === '' || mb_strlen($name) > 200) {
            throw new DomainRuleException('El nombre del contacto es obligatorio (máximo 200 caracteres).');
        }

        $type = ExternalContactType::tryFrom($data['contact_type'] ?? ExternalContactType::Lab->value)
            ?? ExternalContactType::Lab;

        return ExternalContact::query()->create([
            'clinic_id' => $actor->clinic_id,
            'name' => $name,
            'contact_type' => $type,
            'phone' => $this->trimNullable($data['phone'] ?? null),
            'email' => $this->trimNullable($data['email'] ?? null),
            'address' => $this->trimNullable($data['address'] ?? null),
            'notes' => $this->trimNullable($data['notes'] ?? null),
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ExternalContact $contact, array $data, User $actor): ExternalContact
    {
        $this->authorizeManage($actor);
        abort_unless((int) $contact->clinic_id === (int) $actor->clinic_id, 403);

        return DB::transaction(function () use ($contact, $data): ExternalContact {
            if (isset($data['name'])) {
                $name = trim((string) $data['name']);
                if ($name === '') {
                    throw new DomainRuleException('El nombre no puede quedar vacío.');
                }
                $contact->name = $name;
            }
            if (isset($data['contact_type'])) {
                $type = ExternalContactType::tryFrom((string) $data['contact_type']);
                if ($type !== null) {
                    $contact->contact_type = $type;
                }
            }
            foreach (['phone', 'email', 'address', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $contact->{$field} = $this->trimNullable($data[$field]);
                }
            }
            if (array_key_exists('is_active', $data)) {
                $contact->is_active = (bool) $data['is_active'];
            }
            $contact->save();

            return $contact->refresh();
        });
    }

    private function authorizeManage(User $actor): void
    {
        if (! $actor->can('lab_orders.manage')) {
            throw new DomainRuleException('No tienes permiso para gestionar contactos externos.');
        }
    }

    private function trimNullable(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
