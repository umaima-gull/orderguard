<?php

namespace App\Http\Controllers;

use App\Models\Courier;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\WebhookEvent;
use App\Services\Couriers\CourierAdapters;
use App\Services\ShipmentSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CourierWebhookController extends Controller
{
    public function receive(Request $request, string $code, Store $store, ShipmentSyncService $svc)
    {
        $courier = Courier::where('code', $code)->where('is_active', 1)->firstOrFail();
        abort_unless($store->webhook_secret, 403, 'Webhook secret is not set.');

        $raw = $request->getContent();
        $expected = hash_hmac('sha256', $raw, $store->webhook_secret);
        abort_unless(hash_equals($expected, (string) $request->header('X-OrderGuard-Signature')), 401, 'Invalid signature.');

        $payload = json_decode($raw, true);
        abort_unless(is_array($payload), 400, 'Invalid JSON.');

        $extId = substr(hash('sha256', $raw), 0, 64);
        $dup = WebhookEvent::where('source', 'courier')->where('event_type', 'shipment.status')->where('external_id', $extId)->first();
        if ($dup) {
            return response()->json(['status' => $dup->status]);   // duplicate delivery
        }

        $event = WebhookEvent::create([
            'store_id' => $store->id, 'source' => 'courier', 'event_type' => 'shipment.status',
            'external_id' => $extId, 'payload' => $payload, 'status' => 'received', 'attempts' => 1,
        ]);

        try {
            foreach (CourierAdapters::for($courier)->parseWebhook($payload) as $e) {
                $shipment = Shipment::withoutGlobalScopes()
                    ->where('store_id', $store->id)->where('courier_id', $courier->id)
                    ->where('tracking_number', $e['tracking'])->first();

                if ($shipment) {
                    $svc->apply($shipment, $e['raw'], $e['description'] ?? null, $e['location'] ?? null, $e['time'] ?? null);
                }
            }
            $event->status = 'processed';
        } catch (\Throwable $ex) {
            $event->status = 'failed';
            $event->error_message = Str::limit($ex->getMessage(), 480, '');
        }

        $event->processed_at = now();
        $event->save();

        return response()->json(['status' => $event->status]);
    }
}