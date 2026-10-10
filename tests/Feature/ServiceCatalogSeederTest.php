<?php

use App\Models\PriceList;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Services\PriceResolver;
use App\Services\QuantityResolver;
use App\Support\Money;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('catalogo siembra 4 precios conocidos y el resto sin precio', function () {
    $this->seed(ServiceCatalogSeeder::class);

    $normal = PriceList::query()->where('name', 'Normal')->where('is_default', true)->first();
    expect($normal)->not->toBeNull();

    $known = [
        'OPE-RS' => '120.00',
        'OPE-RC' => '160.00',
        'END-GEN' => '550.00',
        'RX-PER' => '15.00',
    ];

    foreach ($known as $code => $amount) {
        $service = Service::query()->where('code', $code)->first();
        $row = ServicePrice::query()
            ->where('service_id', $service->id)
            ->where('price_list_id', $normal->id)
            ->first();

        expect($row?->price)->not->toBeNull()
            ->and((string) $row->price)->toBe($amount);
    }

    $withoutPrice = ServicePrice::query()
        ->where('price_list_id', $normal->id)
        ->whereNull('price')
        ->count();

    expect($withoutPrice)->toBeGreaterThan(0)
        ->and(ServicePrice::query()->where('price', '0.00')->count())->toBe(0)
        ->and(Service::query()->where('code', 'DX-EVA')->value('is_bookable_online'))->toBeTrue();
});

test('PriceResolver usa convenio, cae a Normal y respeta sin precio', function () {
    $this->seed(ServiceCatalogSeeder::class);

    $service = Service::query()->where('code', 'OPE-RS')->first();
    $normal = PriceList::query()->where('is_default', true)->first();
    $convenio = PriceList::query()->create([
        'clinic_id' => 1,
        'name' => 'Convenio Demo',
        'is_default' => false,
        'is_active' => true,
    ]);

    ServicePrice::query()->create([
        'clinic_id' => 1,
        'service_id' => $service->id,
        'price_list_id' => $convenio->id,
        'price' => '99.00',
    ]);

    $resolver = new PriceResolver;

    expect((string) $resolver->for($service, $convenio))->toBe('99.00')
        ->and((string) $resolver->for($service, $normal))->toBe('120.00')
        ->and((string) $resolver->for($service))->toBe('120.00');

    $sinPrecio = Service::query()->where('code', 'DX-EVA')->first();
    $convenioSinFila = PriceList::query()->create([
        'clinic_id' => 1,
        'name' => 'Sin filas',
        'is_default' => false,
        'is_active' => true,
    ]);

    expect($resolver->for($sinPrecio, $convenioSinFila))->toBeNull()
        ->and($resolver->for($sinPrecio))->toBeNull();
});

test('QuantityResolver cuenta piezas o usa 1', function () {
    $this->seed(ServiceCatalogSeeder::class);
    $resolver = new QuantityResolver;

    $resina = Service::query()->where('code', 'OPE-RS')->first();
    $rx = Service::query()->where('code', 'RX-PER')->first();
    $eva = Service::query()->where('code', 'DX-EVA')->first();

    expect($resolver->default($resina, [11, 21]))->toBe('2')
        ->and($resolver->default($resina, []))->toBe('1')
        ->and($resolver->default($rx))->toBe('1')
        ->and($resolver->default($eva))->toBe('1')
        ->and(Money::of('120.00')->compareTo('120.00'))->toBe(0);
});
