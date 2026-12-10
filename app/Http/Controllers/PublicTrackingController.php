<?php

namespace App\Http\Controllers;

use App\Models\RecoveryCase;
use App\Models\Shipment;
use Illuminate\Support\Str;

class PublicTrackingController extends Controller
{
    private const STEPS = [
        'booked'           => 'Booked',
        'picked_up'        => 'Picked up',
        'in_transit'       => 'In transit',
        'out_for_delivery' => 'Out for delivery',
        'delivered'        => 'Delivered',
    ];

    public function show(string $token)
    {
        $s = Shipment::withoutGlobalScopes()
            ->with(['order' => fn ($q) => $q->withoutGlobalScopes()->with('store', 'items'), 'courier', 'events'])
            ->where('tracking_token_hash', hash('sha256', $token))->first();

        if (!$s) {
            return view('track.show', ['state' => 'invalid', 'token' => $token]);
        }
        if (!$s->tracking_token_expires_at || $s->tracking_token_expires_at->isPast()) {
            return view('track.show', ['state' => 'expired', 'token' => $token]);
        }

        $keys = array_keys(self::STEPS);
        $status = $s->status;

        $index = match (true) {
            $status === 'failed_attempt' => 3,
            $status === 'on_hold'        => 2,
            in_array($status, $keys)     => array_search($status, $keys),
            default                      => null,    // returning / returned / cancelled
        };

        $case = RecoveryCase::withoutGlobalScopes()->where('shipment_id', $s->id)
            ->whereNotIn('status', ['delivered', 'returned', 'closed_unresolved'])->first();

        $headline = match ($status) {
            'delivered'      => 'Your parcel was delivered',
            'out_for_delivery' => 'Your parcel is out for delivery',
            'failed_attempt' => 'We could not deliver your parcel',
            'on_hold'        => 'Your parcel is on hold',
            'returning'      => 'Your parcel is on its way back to the seller',
            'returned'       => 'Your parcel was returned to the seller',
            'cancelled'      => 'This shipment was cancelled',
            default          => 'Your parcel is on its way',
        };

        $events = $s->events->where('status', '!=', 'unmapped')->sortByDesc('event_time')->values();

        return view('track.show', [
            'state' => 'ok', 'token' => $token, 'shipment' => $s, 'order' => $s->order,
            'steps' => self::STEPS, 'index' => $index, 'headline' => $headline,
            'events' => $events, 'canFix' => $status === 'failed_attempt' && $case !== null,
        ]);
    }

    /** Customer taps "Fix address or reschedule": open a fresh recovery link. */
    public function recover(string $token)
    {
        $s = Shipment::withoutGlobalScopes()
            ->where('tracking_token_hash', hash('sha256', $token))
            ->where('tracking_token_expires_at', '>', now())->firstOrFail();

        $case = RecoveryCase::withoutGlobalScopes()->where('shipment_id', $s->id)
            ->whereNotIn('status', ['delivered', 'returned', 'closed_unresolved'])->firstOrFail();

        $rt = Str::random(32);
        $case->update([
            'recovery_token_hash'       => hash('sha256', $rt),
            'recovery_token_expires_at' => now()->addHours(48),
        ]);

        return redirect()->route('recover.show', $rt);
    }
}