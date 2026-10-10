<?php

namespace App\Services;

use App\Enums\ChargeMode;
use App\Models\Service;

final class QuantityResolver
{
    /**
     * @param  list<int|string>  $teeth
     */
    public function default(Service $service, array $teeth = []): string
    {
        return match ($service->charge_mode) {
            ChargeMode::PerTooth => (string) max(1, count($teeth)),
            ChargeMode::PerService, ChargeMode::PerUnit => '1',
        };
    }
}
