<?php

namespace App\Services\Couriers;

use App\Models\Courier;
use App\Models\Order;
use App\Models\Shipment;

interface CourierAdapter
{
    /** Parcel book karo. Return: ['tracking_number' => ..., 'reference' => ...] */
    public function book(Order $order, Courier $courier): array;

    /** Courier se naye events poocho. Return: [['raw'=>, 'description'=>, 'location'=>, 'time'=>], ...] */
    public function track(Shipment $shipment): array;

    /** Courier ka webhook payload samjho. Return: [['tracking'=>, 'raw'=>, 'description'=>, 'location'=>, 'time'=>], ...] */
    public function parseWebhook(array $payload): array;
}