<?php

namespace App\Services\Couriers;

use App\Models\Courier;
use App\Models\Order;
use App\Models\Shipment;

class ManualAdapter implements CourierAdapter
{
    public function book(Order $order, Courier $courier): array
    {
        return [
            'tracking_number' => strtoupper(substr($courier->code, 0, 3)) . random_int(1000000, 9999999),
            'reference' => null,
        ];
    }

    public function track(Shipment $shipment): array { return []; }

    public function parseWebhook(array $payload): array { return []; }
}