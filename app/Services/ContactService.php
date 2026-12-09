<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Models\Contact;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Directorio mínimo de contactos externos (DentalPin `contacts`): alta, edición y baja lógica.
 * «Eliminar» solo desactiva: las órdenes de laboratorio antiguas siguen mostrando su laboratorio.
 */
class ContactService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Contact
    {
        $contact = new Contact($this->validated($data));
        $contact->is_active = true;
        $contact->save();

        return $contact;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Contact $contact, array $data): Contact
    {
        $contact->fill($this->validated($data))->save();

        return $contact;
    }

    public function setActive(Contact $contact, bool $active): void
    {
        $contact->update(['is_active' => $active]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data): array
    {
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);

        $valid = Validator::make($data, [
            'name' => ['required', 'string', 'max:200'],
            'contact_type' => ['required', Rule::enum(ContactType::class)],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Escribe el nombre del contacto.',
            'name.max' => 'El nombre admite hasta 200 caracteres.',
            'contact_type.required' => 'Elige el tipo de contacto.',
            'contact_type.enum' => 'Elige un tipo de contacto válido.',
            'phone.max' => 'El teléfono admite hasta 20 caracteres.',
            'email.email' => 'Escribe un correo válido.',
            'address.max' => 'La dirección admite hasta 2000 caracteres.',
            'notes.max' => 'Las notas admiten hasta 2000 caracteres.',
        ])->validate();

        return [
            'name' => $valid['name'],
            'contact_type' => $valid['contact_type'],
            'phone' => $valid['phone'] ?? null,
            'email' => $valid['email'] ?? null,
            'address' => $valid['address'] ?? null,
            'notes' => $valid['notes'] ?? null,
        ];
    }
}
