<?php

use App\Enums\ChargeMode;
use App\Enums\IgvAffectation;
use App\Models\PriceList;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePrice;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $serviceId = null;

    public string $code = '';

    public string $name = '';

    public ?int $category_id = null;

    public string $charge_mode = 'per_service';

    public int $default_duration_min = 30;

    public string $igv_affectation = '10';

    public bool $is_bookable_online = false;

    public string $price = '';

    public string $newCategory = '';

    public function mount(): void
    {
        $this->authorizeManage();
        $this->category_id = ServiceCategory::query()->orderBy('sort_order')->value('id');
    }

    public function edit(int $id): void
    {
        $this->authorizeManage();

        $service = Service::query()->findOrFail($id);
        $list = $this->defaultList(create: false);
        $row = $list ? ServicePrice::query()->where('service_id', $service->id)->where('price_list_id', $list->id)->first() : null;

        $this->serviceId = $service->id;
        $this->code = $service->code;
        $this->name = $service->name;
        $this->category_id = $service->category_id;
        $this->charge_mode = $service->charge_mode->value;
        $this->default_duration_min = $service->default_duration_min;
        $this->igv_affectation = $service->igv_affectation->value;
        $this->is_bookable_online = $service->is_bookable_online;
        $this->price = $row?->price !== null ? (string) $row->price : '';
        $this->resetErrorBag();
    }

    public function resetForm(): void
    {
        $this->serviceId = null;
        $this->code = '';
        $this->name = '';
        $this->charge_mode = ChargeMode::PerService->value;
        $this->default_duration_min = 30;
        $this->igv_affectation = IgvAffectation::Gravado->value;
        $this->is_bookable_online = false;
        $this->price = '';
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->authorizeManage();

        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('services', 'code')->where('clinic_id', $clinicId)->ignore($this->serviceId)],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'category_id' => ['required', Rule::exists('service_categories', 'id')->where('clinic_id', $clinicId)],
            'charge_mode' => ['required', Rule::enum(ChargeMode::class)],
            'default_duration_min' => ['required', 'integer', 'min:5', 'max:480'],
            'igv_affectation' => ['required', Rule::enum(IgvAffectation::class)],
            'is_bookable_online' => ['boolean'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
        ], [
            'code.unique' => 'Ya existe un servicio con ese código.',
            'category_id.exists' => 'Elige una categoría de la clínica.',
            'default_duration_min.min' => 'La duración mínima es de 5 minutos.',
        ], [
            'code' => 'código',
            'name' => 'nombre',
            'category_id' => 'categoría',
            'charge_mode' => 'modo de cobro',
            'default_duration_min' => 'duración',
            'igv_affectation' => 'afectación IGV',
            'price' => 'precio',
        ]);

        DB::transaction(function () use ($validated, $clinicId): void {
            // Al editar no se toca is_active: se cambia solo con toggle().
            $before = $this->serviceId
                ? Service::query()->find($this->serviceId)?->only(['code', 'name', 'category_id', 'default_duration_min'])
                : null;

            $service = $this->serviceId
                ? Service::query()->findOrFail($this->serviceId)
                : new Service(['is_active' => true]);

            $service->fill([
                'clinic_id' => $clinicId,
                'code' => strtoupper($validated['code']),
                'name' => $validated['name'],
                'category_id' => $validated['category_id'],
                'charge_mode' => $validated['charge_mode'],
                'default_duration_min' => $validated['default_duration_min'],
                'igv_affectation' => $validated['igv_affectation'],
                'is_bookable_online' => (bool) ($validated['is_bookable_online'] ?? false),
            ])->save();

            $this->audit(
                $this->serviceId ? 'settings.services.updated' : 'settings.services.created',
                $service,
                $before ?? [],
                ['code' => $service->code, 'name' => $service->name, 'price' => $validated['price'] ?: null],
            );

            $list = $this->defaultList(create: true);

            ServicePrice::query()->updateOrCreate(
                ['service_id' => $service->id, 'price_list_id' => $list->id],
                [
                    'clinic_id' => $clinicId,
                    'price' => $validated['price'] !== null && $validated['price'] !== '' ? Money::of($validated['price']) : null,
                ],
            );
        });

        session()->flash('status', $this->serviceId ? 'Servicio actualizado.' : 'Servicio creado.');
        $this->resetForm();
    }

    public function toggle(int $id): void
    {
        $this->authorizeManage();

        $service = Service::query()->findOrFail($id);
        $old = ['is_active' => $service->is_active];
        $service->update(['is_active' => ! $service->is_active]);
        $this->audit('settings.services.updated', $service, $old, ['is_active' => $service->is_active]);
    }

    public function addCategory(): void
    {
        $this->authorizeManage();

        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'newCategory' => ['required', 'string', 'min:2', 'max:80', Rule::unique('service_categories', 'name')->where('clinic_id', $clinicId)],
        ], [
            'newCategory.unique' => 'Ya existe una categoría con ese nombre.',
        ]);

        $category = ServiceCategory::query()->create([
            'clinic_id' => $clinicId,
            'name' => $validated['newCategory'],
            'sort_order' => (int) ServiceCategory::query()->max('sort_order') + 1,
        ]);
        $this->audit('settings.services.updated', $category, [], ['category' => $category->name]);

        $this->newCategory = '';
        session()->flash('status', 'Categoría creada.');
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('services.manage'), 403);
    }

    /** @param array<string, mixed> $old @param array<string, mixed> $new */
    private function audit(string $action, \Illuminate\Database\Eloquent\Model $model, array $old, array $new): void
    {
        app(\App\Services\AuditLogger::class)->log($action, $model, $old, $new);
    }

    /** Lista de precios por defecto de la clínica; con create=true la crea si falta (primer uso). */
    private function defaultList(bool $create): ?PriceList
    {
        $clinicId = (int) auth()->user()->clinic_id;

        $list = PriceList::query()->where('is_default', true)->first();

        if ($list === null && $create) {
            $list = PriceList::query()->create([
                'clinic_id' => $clinicId,
                'name' => 'Normal',
                'is_default' => true,
                'is_active' => true,
            ]);
        }

        return $list;
    }

    public function with(): array
    {
        $list = $this->defaultList(create: false);
        $prices = $list
            ? ServicePrice::query()->where('price_list_id', $list->id)->get()->keyBy('service_id')
            : collect();

        return [
            'categories' => ServiceCategory::query()
                ->with(['services' => fn ($q) => $q->withTrashed()->orderBy('code')])
                ->orderBy('sort_order')
                ->get(),
            'prices' => $prices,
            'hasCatalog' => ServiceCategory::query()->exists(),
            'chargeModes' => ChargeMode::cases(),
            'igvOptions' => IgvAffectation::cases(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Servicios y precios" subtitle="Catálogo de tratamientos, modo de cobro y precio de lista Normal." back="{{ route('settings.index') }}">
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <div class="grid gap-5 nav:grid-cols-[minmax(0,1fr)_340px]">
        <section aria-labelledby="catalog-title" class="min-w-0 space-y-4">
            <h2 id="catalog-title" class="sr-only">Catálogo</h2>

            @if (! $hasCatalog)
                <div class="card">
                    <x-empty-state icon="ph-first-aid-kit" title="Todavía no hay servicios">
                        Crea una categoría y luego el primer servicio con el formulario de la derecha.
                    </x-empty-state>
                </div>
            @endif

            @foreach ($categories as $category)
                <div class="card overflow-hidden">
                    <h3 class="border-b border-line px-4 py-3 text-sm font-bold text-ink">{{ $category->name }}</h3>
                    @if ($category->services->isEmpty())
                        <p class="px-4 py-3 text-sm text-mute">Sin servicios en esta categoría.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[640px] text-left text-sm">
                                <thead class="text-xs uppercase tracking-wide text-mute">
                                    <tr>
                                        <th scope="col" class="px-4 py-2 font-medium">Código</th>
                                        <th scope="col" class="px-4 py-2 font-medium">Servicio</th>
                                        <th scope="col" class="px-4 py-2 font-medium">Cobro</th>
                                        <th scope="col" class="px-4 py-2 font-medium">Min.</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">Precio</th>
                                        <th scope="col" class="px-4 py-2 font-medium">Estado</th>
                                        <th scope="col" class="px-4 py-2"><span class="sr-only">Acciones</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($category->services as $service)
                                        <tr class="border-t border-line {{ $service->trashed() ? 'opacity-60' : '' }}">
                                            <td class="px-4 py-2 font-mono text-xs">{{ $service->code }}</td>
                                            <td class="px-4 py-2 text-ink">{{ $service->name }}</td>
                                            <td class="px-4 py-2">{{ $service->charge_mode->label() }}</td>
                                            <td class="px-4 py-2">{{ $service->default_duration_min }}</td>
                                            <td class="px-4 py-2 text-right tabular-nums">
                                                @if ($prices->get($service->id)?->price)
                                                    S/ {{ $prices->get($service->id)->price }}
                                                @else
                                                    <span class="text-mute">Sin precio</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2">{{ $service->is_active ? 'Activo' : 'Inactivo' }}</td>
                                            <td class="px-4 py-2 text-right whitespace-nowrap">
                                                <button type="button" wire:click="edit({{ $service->id }})" class="btn-ghost text-sm">Editar</button>
                                                <button type="button" wire:click="toggle({{ $service->id }})" class="btn-ghost text-sm">{{ $service->is_active ? 'Desactivar' : 'Activar' }}</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>

        <aside class="space-y-4 nav:sticky nav:top-6 nav:self-start">
            <form wire:submit="save" class="card space-y-4 p-5" novalidate>
                <h2 class="font-bold text-ink">{{ $serviceId ? 'Editar servicio' : 'Nuevo servicio' }}</h2>

                <x-form-error-summary />

                <div class="grid gap-4 sm:grid-cols-2 nav:grid-cols-1">
                    <x-input name="code" label="Código" wire:model="code" maxlength="20" hint="Ej.: OPE-RC" />
                    <x-select name="category_id" label="Categoría" wire:model="category_id" placeholder="Elige una categoría">
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </x-select>
                </div>

                <x-input name="name" label="Nombre del servicio" wire:model="name" maxlength="150" />

                <div class="grid gap-4 sm:grid-cols-2 nav:grid-cols-1">
                    <x-select name="charge_mode" label="Modo de cobro" wire:model="charge_mode" :placeholder="null">
                        @foreach ($chargeModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-input name="default_duration_min" type="number" min="5" max="480" label="Duración (min)" wire:model="default_duration_min" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2 nav:grid-cols-1">
                    <x-select name="igv_affectation" label="Afectación IGV" wire:model="igv_affectation" :placeholder="null">
                        @foreach ($igvOptions as $igv)
                            <option value="{{ $igv->value }}">{{ $igv->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-money name="price" label="Precio lista Normal" wire:model="price" hint="Vacío = sin precio" />
                </div>

                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" wire:model="is_bookable_online" class="size-4 accent-[var(--color-primary,#0E7490)]">
                    Reservable en línea
                </label>

                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">{{ $serviceId ? 'Guardar cambios' : 'Crear servicio' }}</button>
                    @if ($serviceId)
                        <button type="button" wire:click="resetForm" class="btn-outline">Cancelar</button>
                    @endif
                </div>
            </form>

            <form wire:submit="addCategory" class="card space-y-3 p-5" novalidate>
                <h2 class="font-bold text-ink">Nueva categoría</h2>
                <x-input name="newCategory" label="Nombre" wire:model="newCategory" maxlength="80" />
                <button type="submit" class="btn-outline" wire:loading.attr="disabled">Agregar categoría</button>
            </form>
        </aside>
    </div>
</div>
