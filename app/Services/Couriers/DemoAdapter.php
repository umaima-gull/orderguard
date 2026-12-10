<?php

namespace App\Services\Couriers;

use App\Models\Courier;
use App\Models\Order;
use App\Models\Shipment;

class DemoAdapter implements CourierAdapter
{
    public function book(Order $order, Courier $courier): array
    {
        return ['tracking_number' => 'DEMO' . random_int(1000000, 9999999), 'reference' => 'DEMO-BOOKING'];
    }

    /** Har sync par parcel ek qadam aage badhta hai. Kuch parcels (1 in 3) pehli koshish mein fail hote hain. */
    public function track(Shipment $shipment): array
    {
        $failsFirstTime = (int) $shipment->attempt_count === 0 && crc32($shipment->tracking_number) % 3 === 0;

        $next = match ($shipment->status) {
            'booked'           => ['PICKED_UP', 'Parcel picked up from the seller.'],
            'picked_up'        => ['IN_TRANSIT', 'Parcel is on its way.'],
            'in_transit'       => ['OUT_FOR_DELIVERY', 'Parcel is out for delivery.'],
            'out_for_delivery' => $failsFirstTime
                ? ['CONSIGNEE_NOT_AVAILABLE', 'Consignee not available at the address.']
                : ['DELIVERED', 'Parcel delivered to the customer.'],
            default            => null,   // failed_attempt waits for the recovery flow
        };

        if (!$next) {
            return [];
        }

        return [['raw' => $next[0], 'description' => $next[1], 'location' => $shipment->delivery_city, 'time' => now()]];
    }

    public function parseWebhook(array $payload): array
    {
        if (empty($payload['tracking']) || empty($payload['status'])) {
            return [];
        }

        return [[
            'tracking'    => $payload['tracking'],
            'raw'         => $payload['status'],
            'description' => $payload['message'] ?? null,
            'location'    => $payload['location'] ?? null,
            'time'        => $payload['time'] ?? null,
        ]];
    }
}