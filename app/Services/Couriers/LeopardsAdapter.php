<?php

namespace App\Services\Couriers;

use App\Models\Courier;
use App\Models\Order;
use App\Models\Shipment;

/**
 * TEMPLATE: Leopards ki official API documentation milne par bharo.
 * Credentials: CourierAccount->credentials (Crypt::decryptString + json_decode).
 * Har naye courier ke liye is file ki copy banao aur CourierAdapters mein register karo.
 */
class LeopardsAdapter implements CourierAdapter
{
    public function book(Order $order, Courier $courier): array
    {
        // TODO: docs ke mutabiq booking API call
        return (new ManualAdapter)->book($order, $courier);
    }

    public function track(Shipment $shipment): array
    {
        // TODO: docs ke mutabiq tracking API call, phir events ['raw','description','location','time'] mein badlo
        return [];
    }

    public function parseWebhook(array $payload): array
    {
        // TODO: docs ke mutabiq payload parse karo
        return [];
    }
}