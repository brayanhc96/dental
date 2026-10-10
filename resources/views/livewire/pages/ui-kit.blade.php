<?php

use App\Exceptions\DomainRuleException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Validate('required|min:3', as: 'nombre completo')]
    public string $name = '';

    #[Validate('required|regex:/^9\d{8}$/', as: 'celular', message: ['regex' => 'Ingresa un celular válido de 9 dígitos que empiece con 9 (ej. 987 654 321).'])]
    public string $phone = '';

    public string $phone_country = '51';

    public string $document_type = 'dni';

    #[Validate('required|digits:8', as: 'DNI')]
    public string $document_number = '';

    #[Validate('required|date|before:today', as: 'fecha de nacimiento')]
    public string $birth_date = '';

    #[Validate('required|decimal:0,2|gt:0', as: 'monto')]
    public string $amount = '';

    public string $sex = '';

    public string $notes = '';

    public function save(): void
    {
        $this->validate();
        $this->dispatch('toast', message: 'Datos guardados.');
    }

    public function businessRule(): void
    {
        throw new DomainRuleException('El horario se cruza con otra cita del profesional. Elige otro horario.', 'birth_date');
    }

    public function voidSomething(string $reason): void
    {
        $this->dispatch('toast', message: "Anulado. Motivo: $reason", type: 'warn');
    }
}; ?>

<div>
    <x-page-header title="Componentes" subtitle="Referencia de UI · solo en entorno local">
        <x-slot:actions>
            <button type="button" class="btn-outline" x-on:click="$dispatch('toast', { message: 'Aviso informativo.', type: 'info' })">Probar aviso</button>
            <x-confirm-dialog title="¿Anular este registro?" action="voidSomething" confirm="Anular" danger reason>
                <x-slot:trigger><button type="button" class="btn-danger">Anular…</button></x-slot:trigger>
                El registro queda en el historial como anulado. Esta acción no se puede deshacer.
            </x-confirm-dialog>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 nav:grid-cols-[1fr_360px]">
        <form wire:submit="save" class="card p-5 xs:p-6" novalidate>
            <h2 class="mb-4 text-lg font-bold">Formulario de ejemplo</h2>
            <x-form-error-summary />
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="name" label="Nombre completo" wire:model.blur="name" autocomplete="name" />
                <x-document-input name="document_number" type="document_type" wire:model.blur="document_number" />
                <x-phone name="phone" country="phone_country" wire:model.blur="phone" />
                <x-date name="birth_date" label="Fecha de nacimiento" wire:model="birth_date" />
                <x-money name="amount" label="Monto" wire:model.blur="amount" />
                <x-select name="sex" label="Sexo" wire:model="sex">
                    <option value="female">Femenino</option>
                    <option value="male">Masculino</option>
                    <option value="other">Otro / no indica</option>
                </x-select>
                <div class="md:col-span-2">
                    <x-textarea name="notes" label="Notas" hint="Opcional." wire:model="notes" />
                </div>
            </div>
            <div class="mt-6 flex flex-wrap gap-2">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Guardar</button>
                <button type="button" class="btn-outline" wire:click="businessRule">Probar regla de negocio</button>
            </div>
        </form>

        <div class="space-y-4">
            <div class="card p-5">
                <h2 class="mb-3 text-lg font-bold">Botones</h2>
                <div class="flex flex-wrap gap-2">
                    <button class="btn-primary">Primario</button>
                    <button class="btn-accent">Acento</button>
                    <button class="btn-outline">Contorno</button>
                    <button class="btn-ghost">Discreto</button>
                </div>
            </div>
            <div class="card p-5">
                <h2 class="mb-3 text-lg font-bold">Cifras</h2>
                <p class="num text-3xl font-semibold text-accent">{{ fmt_money('2330') }}</p>
                <p class="mt-1 text-sm text-mute">{{ App\Support\AmountInWords::soles('2330') }}</p>
            </div>
            <div class="card p-5">
                <h2 class="mb-3 text-lg font-bold">Odontograma (NTS 188)</h2>
                <div class="flex gap-3 text-sm">
                    <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-full bg-odonto-blue"></span>Buen estado</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-full bg-odonto-red"></span>Mal estado</span>
                </div>
            </div>
        </div>
    </div>
</div>
