<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    use \App\Models\Concerns\BelongsToStore;
    protected $guarded = [];
        protected $hidden = ['tracking_token_hash'];
    protected $casts = [
                'tracking_token_expires_at' => 'datetime',
        'is_exception' => 'boolean', 'dispatched_at' => 'datetime', 'last_event_at' => 'datetime',
        'delivered_at' => 'datetime', 'returned_at' => 'datetime',
    ];
        /** Naya tracking token banata hai (purana band ho jata hai). Asli token sirf yahin milta hai. */
    public function issueTrackingToken(): string
    {
        $token = \Illuminate\Support\Str::random(32);
        $this->forceFill([
            'tracking_token_hash'       => hash('sha256', $token),
            'tracking_token_expires_at' => now()->addDays(60),
        ])->save();

        return $token;
    }

    public function order()   { return $this->belongsTo(Order::class); }
    public function courier() { return $this->belongsTo(Courier::class); }
    public function events()  { return $this->hasMany(ShipmentEvent::class); }
}