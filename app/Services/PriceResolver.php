<?php

namespace App\Services;

use App\Models\PriceList;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Support\Money;

final class PriceResolver
{
    public function for(Service $service, ?PriceList $list = null): ?Money
    {
        $list ??= PriceList::query()
            ->where('clinic_id', $service->clinic_id)
            ->where('is_default', true)
            ->first();

        if ($list === null) {
            return null;
        }

        $row = ServicePrice::query()
            ->where('service_id', $service->id)
            ->where('price_list_id', $list->id)
            ->first();

        if ($row?->price !== null) {
            return $row->price;
        }

        if ($list->is_default) {
            return null;
        }

        return $this->for($service, PriceList::query()
            ->where('clinic_id', $service->clinic_id)
            ->where('is_default', true)
            ->first());
    }
}
