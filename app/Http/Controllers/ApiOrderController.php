<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ApiOrderController extends Controller
{
    public function store(Request $request, OrderImporter $importer)
    {
        $store = $request->attributes->get('api_store');

        $p = $request->validate([
            'order_id'              => 'required|string|max:100',
            'order_number'          => 'nullable|string|max:50',
            'payment_method'        => 'nullable|in:cod,prepaid',
            'subtotal'              => 'nullable|numeric|min:0',
            'discount'              => 'nullable|numeric|min:0',
            'total'                 => 'required|numeric|min:0',
            'currency'              => 'nullable|string|size:3',
            'placed_at'             => 'nullable|date',
            'ip'                    => 'nullable|ip',
            'customer'              => 'required|array',
            'customer.id'           => 'nullable|string|max:100',
            'customer.name'         => 'required|string|max:150',
            'customer.phone'        => 'nullable|string|max:30',
            'customer.email'        => 'nullable|email|max:190',
            'shipping'              => 'nullable|array',
            'shipping.address1'     => 'nullable|string|max:255',
            'shipping.address2'     => 'nullable|string|max:255',
            'shipping.city'         => 'nullable|string|max:100',
            'shipping.state'        => 'nullable|string|max:100',
            'shipping.postal_code'  => 'nullable|string|max:20',
            'shipping.country'      => 'nullable|string|size:2',
            'items'                 => 'required|array|min:1|max:100',
            'items.*.name'          => 'required|string|max:255',
            'items.*.sku'           => 'nullable|string|max:100',
            'items.*.quantity'      => 'required|integer|min:1',
            'items.*.price'         => 'required|numeric|min:0',
        ]);

        $c = $p['customer'];
        $s = $p['shipping'] ?? [];
        $cod = ($p['payment_method'] ?? 'cod') !== 'prepaid';
        $total = (float) $p['total'];
        $discount = (float) ($p['discount'] ?? 0);

        $d = [
            'external_id'  => (string) $p['order_id'],
            'number'       => $p['order_number'] ?? ('#' . substr($p['order_id'], 0, 45)),
            'cod'          => $cod,
            'subtotal'     => (float) ($p['subtotal'] ?? ($total + $discount)),
            'discount'     => $discount,
            'total'        => $total,
            'currency'     => isset($p['currency']) ? strtoupper($p['currency']) : null,
            'customer_ext' => $c['id'] ?? null,
            'name'         => $c['name'],
            'phone'        => $c['phone'] ?? null,
            'phone_norm'   => $this->normalize($c['phone'] ?? null),
            'email'        => $c['email'] ?? null,
            'address1'     => $s['address1'] ?? null,
            'address2'     => $s['address2'] ?? null,
            'city'         => $s['city'] ?? null,
            'state'        => $s['state'] ?? null,
            'zip'          => $s['postal_code'] ?? null,
            'country'      => isset($s['country']) ? strtoupper($s['country']) : null,
            'ip'           => $p['ip'] ?? null,
            'placed_at'    => isset($p['placed_at']) ? Carbon::parse($p['placed_at']) : now(),
            'items'        => collect($p['items'])->map(fn ($i) => [
                'sku' => $i['sku'] ?? null, 'name' => $i['name'],
                'qty' => (int) $i['quantity'], 'price' => (float) $i['price'],
            ])->all(),
        ];

        $existed = Order::withoutGlobalScopes()
            ->where('store_id', $store->id)->where('external_order_id', $d['external_id'])->exists();

        $order = $importer->import($store, 'api', $d);

        return response()->json($this->present($order->id), $existed ? 200 : 201);
    }

    public function show(Request $request, string $externalId)
    {
        $store = $request->attributes->get('api_store');

        $order = Order::withoutGlobalScopes()
            ->where('store_id', $store->id)->where('external_order_id', $externalId)->first();

        if (!$order) {
            return response()->json(['error' => 'not_found', 'message' => 'No order with this id.'], 404);
        }

        return response()->json($this->present($order->id));
    }

    private function present(int $id): array
    {
        $o = Order::withoutGlobalScopes()->with('latestRisk.factors', 'shipments.courier')->findOrFail($id);
        $r = $o->latestRisk;
        $sh = $o->shipments->first();

        return [
            'id'                  => $o->external_order_id,
            'order_number'        => $o->order_number,
            'status'              => $o->status,
            'verification_status' => $o->verification_status,
            'merchant_decision'   => $o->merchant_decision,
            'risk' => $r ? [
                'score'              => $r->score,
                'level'              => $r->risk_level,
                'recommended_action' => $r->recommended_action,
                'factors'            => $r->factors->map(fn ($f) => [
                    'code' => $f->factor_code, 'label' => $f->label,
                    'description' => $f->description, 'impact' => $f->score_impact,
                ])->values(),
            ] : null,
            'shipment' => $sh ? [
                'tracking_number' => $sh->tracking_number,
                'courier'         => $sh->courier->name ?? null,
                'status'          => $sh->status,
            ] : null,
        ];
    }

    private function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone ?? '');
        if ($digits === '') return null;
        if (str_starts_with($digits, '0')) $digits = '92' . substr($digits, 1);

        return substr($digits, 0, 20);
    }
}