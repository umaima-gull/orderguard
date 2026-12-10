<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Services\ShipmentSyncService;
use Illuminate\Console\Command;

class SyncShipments extends Command
{
    protected $signature = 'shipments:sync';
    protected $description = 'Ask couriers for the latest status of active shipments';

    public function handle(ShipmentSyncService $svc)
    {
        $shipments = Shipment::with('courier')
            ->whereIn('status', ['booked', 'picked_up', 'in_transit', 'out_for_delivery', 'on_hold'])
            ->whereHas('courier', fn ($q) => $q->where('supports_api', 1))
            ->get();

        $r = $svc->syncMany($shipments);
        $this->info("Checked {$r['checked']}, updated {$r['updated']}, errors {$r['errors']}.");
    }
}