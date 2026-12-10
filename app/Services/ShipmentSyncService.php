<?php

namespace App\Services;

use App\Models\RecoveryCase;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Services\Couriers\CourierAdapters;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShipmentSyncService
{
    private const FINAL = ['delivered', 'returned', 'cancelled'];

    /** Courier se poochkar shipments update karo. */
    public function syncMany($shipments): array
    {
        $result = ['checked' => 0, 'updated' => 0, 'errors' => 0];

        foreach ($shipments as $s) {
            $result['checked']++;
            try {
                foreach (CourierAdapters::for($s->courier)->track($s) as $e) {
                    $res = $this->apply($s->fresh(), $e['raw'], $e['description'] ?? null, $e['location'] ?? null, $e['time'] ?? null);
                    if ($res === 'applied') {
                        $result['updated']++;
                    }
                }
            } catch (\Throwable $ex) {
                $result['errors']++;
                Log::warning('Shipment sync failed for ' . $s->tracking_number . ': ' . $ex->getMessage());
            }
        }

        return $result;
    }

    /** Ek courier event lagao. Return: applied | duplicate | unmapped | ignored */
    public function apply(Shipment $s, string $raw, ?string $desc = null, ?string $loc = null, $time = null): string
    {
        $time = $time ? Carbon::parse($time) : now();

        if (ShipmentEvent::where('shipment_id', $s->id)->where('raw_status', $raw)->where('event_time', $time)->exists()) {
            return 'duplicate';
        }

        $map = DB::table('courier_status_map')->where('courier_id', $s->courier_id)->where('raw_status', $raw)->first();
        $failed = $map && $map->status === 'failed_attempt';

        ShipmentEvent::create([
            'shipment_id' => $s->id,
            'status'      => $map->status ?? 'unmapped',
            'raw_status'  => $raw,
            'description' => $desc,
            'location'    => $loc ?: $s->delivery_city,
            'is_exception'=> $failed ? 1 : 0,
            'event_time'  => $time,
        ]);

        if (!$map) {
            Log::warning("Unmapped courier status '{$raw}' for courier #{$s->courier_id}");
            return 'unmapped';
        }
        if (in_array($s->status, self::FINAL, true)) {
            return 'ignored';   // parcel is already closed
        }

        $s->loadMissing('order.store');
        $order = $s->order;

        $update = ['status' => $map->status, 'is_exception' => $failed ? 1 : 0, 'last_event_at' => $time];
        if ($failed) {
            $update['failure_reason'] = $map->failure_reason !== 'none' ? $map->failure_reason : 'other';
            $update['attempt_count']  = (int) $s->attempt_count + 1;
        }
        if ($map->status === 'delivered') {
            $update['delivered_at']  = $time;
            $update['cod_collected'] = $s->cod_amount;
        }
        if ($map->status === 'returned') {
            $update['returned_at'] = $time;
        }
        $s->update($update);

        if ($map->status === 'delivered') {
            $order->update(['status' => 'delivered', 'delivered_at' => $time]);
        } elseif ($map->status === 'returned') {
            $order->update(['status' => 'returned']);
        }

        if ($failed) {
            Notifier::merchant(
                $order->store,
                'Delivery failed',
                'Shipment ' . $s->tracking_number . ' for ' . $order->order_number . ' failed: '
                    . str_replace('_', ' ', $update['failure_reason']) . '. A recovery case was opened.',
                $order->id
            );

            if (!RecoveryCase::where('shipment_id', $s->id)->exists()) {
                $type = $update['failure_reason'];
                RecoveryCase::create([
                    'store_id'       => $s->store_id,
                    'case_number'    => 'RC-' . str_pad(((int) DB::table('recovery_cases')->max('id')) + 1, 4, '0', STR_PAD_LEFT),
                    'order_id'       => $order->id,
                    'shipment_id'    => $s->id,
                    'customer_id'    => $order->customer_id,
                    'exception_type' => $type,
                    'status'         => 'open',
                    'priority'       => $type === 'address_issue' ? 'high' : 'normal',
                    'amount_at_risk' => $s->cod_amount,
                    'outcome'        => 'pending',
                    'opened_at'      => now(),
                    'due_at'         => now()->addDay(),
                ]);
            }
        }

        // Close the linked recovery case
        if (in_array($map->status, ['delivered', 'returned'], true)) {
            $case = RecoveryCase::where('shipment_id', $s->id)->first();
            if ($case) {
                $case->update([
                    'status'            => $map->status,
                    'outcome'           => $map->status === 'delivered' ? 'recovered' : 'returned',
                    'revenue_recovered' => $map->status === 'delivered' ? $case->amount_at_risk : 0,
                    'resolved_at'       => now(),
                ]);
            }
        }

        if ($order->customer_id) {
            DB::statement('CALL sp_refresh_customer_stats(?)', [$order->customer_id]);
        }

        return 'applied';
    }
}