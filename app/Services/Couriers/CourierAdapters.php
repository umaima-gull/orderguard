<?php

namespace App\Services\Couriers;

use App\Models\Courier;

class CourierAdapters
{
    public static function for(Courier $courier): CourierAdapter
    {
        return match ($courier->code) {
            'demo'     => new DemoAdapter,
            'leopards' => new LeopardsAdapter,
            default    => new ManualAdapter,
        };
    }
}