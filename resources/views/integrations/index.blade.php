@extends('layouts.app')

@section('title', 'Integrations')
@section('crumb', 'Integrations')

@section('content')

<section class="welcome">
  <div>
    <div class="eyebrow">{{ now()->format('l, F j, Y') }}</div>
    <h1><em>Integrations</em></h1>
    <p>Connect your store so new orders arrive and get scored automatically.</p>
  </div>
  <div class="welcome-actions">
    <form method="POST" action="{{ route('integrations.sync') }}">@csrf
      <button class="btn" type="submit"><svg class="ic sm" aria-hidden="true"><use href="#i-refresh"/></svg>Sync now</button>
    </form>
  </div>
</section>

@if(session('status'))
  <div class="flash">{{ session('status') }}</div>
@endif
@if($errors->any())
  <div class="flash" style="background:#ffe6ea;border-color:#fcdbe1;color:#b30d23">{{ $errors->first() }}</div>
@endif

<section class="kpis">
  <article class="kpi">
    <div class="kpi-head"><span class="kpi-label">Connection</span></div>
    <div class="kpi-value" style="font-size:22px">{{ ucfirst($store->status) }}</div>
    <div class="kpi-foot">{{ ucfirst($store->platform) }} · {{ $store->domain ?: 'no domain' }}</div>
  </article>
  <article class="kpi">
    <div class="kpi-head"><span class="kpi-label">Last sync</span></div>
    <div class="kpi-value" style="font-size:22px">{{ $store->last_synced_at?->diffForHumans() ?? 'Never' }}</div>
    <div class="kpi-foot">Sync is simulated for now</div>
  </article>
  <article class="kpi">
    <div class="kpi-head"><span class="kpi-label">Events processed</span></div>
    <div class="kpi-value">{{ $counts['processed'] ?? 0 }}</div>
    <div class="kpi-foot">{{ $counts['ignored'] ?? 0 }} ignored</div>
  </article>
  <article class="kpi">
    <div class="kpi-head"><span class="kpi-label">Events failed</span></div>
    <div class="kpi-value">{{ $counts['failed'] ?? 0 }}</div>
    <div class="kpi-foot">Use Retry in the log</div>
  </article>
</section>

<section class="detail-grid">

  <div>
    <article class="card" style="margin-bottom:14px">
      <div class="card-head"><div><h3>Store connection</h3><p>Credentials are encrypted and never shown again</p></div></div>
      <form method="POST" action="{{ route('integrations.update') }}">
        @csrf
        <dl class="kv" style="margin-bottom:14px;align-items:center">
          <dt>Platform</dt>
          <dd>
            <select class="select" name="platform">
              @foreach(['shopify' => 'Shopify', 'woocommerce' => 'WooCommerce', 'manual' => 'Manual', 'custom_api' => 'Custom API'] as $k => $v)
                <option value="{{ $k }}" @selected(old('platform', $store->platform) === $k)>{{ $v }}</option>
              @endforeach
            </select>
          </dd>
          <dt>Store domain</dt>
          <dd><input class="select" style="min-width:260px" type="text" name="domain" value="{{ old('domain', $store->domain) }}" placeholder="my-store.myshopify.com"></dd>
          <dt>External store ID</dt>
          <dd><input class="select" type="text" name="external_store_id" value="{{ old('external_store_id', $store->external_store_id) }}"></dd>
          <dt>API key</dt>
          <dd><input class="select" style="min-width:260px" type="text" name="api_key" autocomplete="off" value="{{ old('api_key', $store->api_key) }}"></dd>
          <dt>Access token</dt>
          <dd><input class="select" style="min-width:260px" type="password" name="access_token" autocomplete="off" placeholder="{{ $hasToken ? 'Saved (leave blank to keep)' : 'Not set' }}"></dd>
          <dt>API secret</dt>
          <dd><input class="select" style="min-width:260px" type="password" name="api_secret" autocomplete="off" placeholder="{{ $hasSecret ? 'Saved (leave blank to keep)' : 'Not set' }}"></dd>
        </dl>
        <div class="btn-row">
          <button class="btn primary" type="submit">Save connection</button>
        </div>
      </form>
      <form method="POST" action="{{ route('integrations.disconnect') }}" style="margin-top:10px" onsubmit="return confirm('Disconnect this store?')">
        @csrf<button class="select no" type="submit">Disconnect store</button>
      </form>
    </article>

    <article class="card">
      <div class="card-head"><div><h3>Webhooks</h3><p>Add these in your store so new orders are sent to OrderGuard</p></div></div>

      @foreach(['shopify' => 'Shopify: topic "Order creation", format JSON', 'woocommerce' => 'WooCommerce: topic "Order created"'] as $src => $hint)
        <div class="action-block">
          <b>{{ $hint }}</b>
          <input class="select" style="width:100%" type="text" readonly value="{{ $urls[$src] }}" onclick="this.select()">
        </div>
      @endforeach

      <div class="action-block" style="border-bottom:0">
        <b>Webhook secret (signing key)</b>
        <details class="cred">
          <summary>Show secret</summary>
          <input class="select" style="width:100%;margin-top:8px" type="text" readonly value="{{ $store->webhook_secret }}" onclick="this.select()">
        </details>
        <form method="POST" action="{{ route('integrations.secret') }}" onsubmit="return confirm('Old secret will stop working. Continue?')" style="margin-top:8px">
          @csrf<button class="select" type="submit">Regenerate secret</button>
        </form>
      </div>

      <div class="insight">
        Every request is checked with an HMAC signature using this secret. Shopify and WooCommerce cannot reach <b>localhost</b>.
        To test with a real store, expose your app with a tunnel (for example ngrok) and use that public URL.
      </div>
    </article>
  </div>

  <div>
    <article class="card">
      <div class="card-head"><div><h3>Send test order</h3><p>Creates a sample order through the real webhook flow</p></div></div>
      <p style="font-size:11px;color:#6d666b;margin:0 0 12px">
        A new customer, order and items are created, then the order is scored by your fraud rules.
      </p>
      <div class="btn-row">
        <form method="POST" action="{{ route('integrations.test') }}">@csrf
          <input type="hidden" name="source" value="shopify"><button class="btn primary" type="submit">Test Shopify order</button></form>
        <form method="POST" action="{{ route('integrations.test') }}">@csrf
          <input type="hidden" name="source" value="woocommerce"><button class="btn" type="submit">Test WooCommerce order</button></form>
      </div>
    </article>
        <article class="card" style="margin-top:14px">
      <div class="card-head"><div><h3>API keys</h3><p>For websites that send orders to OrderGuard</p></div></div>

      @if(session('new_api_key'))
        <div class="flash">
          <b>Copy your key now. It is shown only once:</b>
          <input class="select" style="width:100%;margin-top:6px" readonly value="{{ session('new_api_key') }}" onclick="this.select()">
        </div>
      @endif

      <form method="POST" action="{{ route('integrations.keys.create') }}" class="inline-form" style="flex-wrap:wrap;margin-bottom:10px">
        @csrf
        <input class="select" type="text" name="name" placeholder="Key name, e.g. My website" maxlength="100" required>
        <button class="select ok" type="submit">Create key</button>
      </form>

      @forelse($keys as $k)
        <div class="factor">
          <div><b>{{ $k->name }}</b><small>{{ $k->key_prefix }}… · last used {{ $k->last_used_at ? \Illuminate\Support\Carbon::parse($k->last_used_at)->diffForHumans() : 'never' }}</small></div>
          <form method="POST" action="{{ route('integrations.keys.revoke', $k->id) }}" onsubmit="return confirm('Revoke this key?')">@csrf<button class="select no" type="submit">Revoke</button></form>
        </div>
      @empty
        <div class="insight">No API keys yet.</div>
      @endforelse

      <div class="insight" style="margin-top:10px">
        Send orders with <b>POST {{ url('/api/v1/orders') }}</b> and header <b>Authorization: Bearer YOUR_KEY</b>. Check an order with <b>GET /api/v1/orders/{your order id}</b>.
      </div>
    </article>
        <article class="card" style="margin-top:14px">
      <div class="card-head"><div><h3>Connect any website</h3><p>Copy one snippet, replace YOUR_KEY, and you are done</p></div></div>

      @php $endpoint = url('/api/v1/orders'); @endphp

      <details class="cred" open>
        <summary>PHP</summary>
<pre class="code">$response = Http::withToken('YOUR_KEY')->post('{{ $endpoint }}', [
    'order_id' => $order->id,
    'total'    => $order->total,
    'payment_method' => 'cod',
    'customer' => ['name' => $order->name, 'phone' => $order->phone],
    'shipping' => ['address1' => $order->address, 'city' => $order->city, 'country' => 'PK'],
    'items'    => [['name' => 'Product', 'quantity' => 1, 'price' => $order->total]],
]);
$risk = $response->json('risk.level');   // low | medium | high</pre>
      </details>

      <details class="cred">
        <summary>JavaScript (Node)</summary>
<pre class="code">const res = await fetch('{{ $endpoint }}', {
  method: 'POST',
  headers: { 'Authorization': 'Bearer YOUR_KEY', 'Content-Type': 'application/json' },
  body: JSON.stringify({
    order_id: 'WEB-1001', total: 6500, payment_method: 'cod',
    customer: { name: 'Test Buyer', phone: '0300 5551234' },
    shipping: { address1: 'House 5', city: 'Lahore', country: 'PK' },
    items: [{ name: 'Smartwatch', quantity: 1, price: 6500 }]
  })
});
const data = await res.json();   // data.risk.level</pre>
      </details>

      <details class="cred">
        <summary>cURL</summary>
<pre class="code">curl -X POST {{ $endpoint }} \
  -H "Authorization: Bearer YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"order_id":"WEB-1001","total":6500,"customer":{"name":"Test Buyer"},"items":[{"name":"Item","quantity":1,"price":6500}]}'</pre>
      </details>

      <div class="insight" style="margin-top:10px">Only your API key is needed. Never put the key in public browser code. Call OrderGuard from your server.</div>
    </article>
  </div>
</section>

<article class="card">
  <div class="card-head">
    <div><h3>Webhook log</h3><p>Latest 25 events</p></div>
    <form method="GET" class="inline-form">
      <select class="select" name="status" onchange="this.form.submit()">
        <option value="">All statuses</option>
        @foreach(['received','processing','processed','failed','ignored'] as $s)
          <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>
        @endforeach
      </select>
    </form>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>RECEIVED</th><th>SOURCE</th><th>EVENT</th><th>EXTERNAL ID</th><th>STATUS</th><th>TRIES</th><th>ERROR</th><th>ACTION</th></tr></thead>
      <tbody>
      @forelse($events as $e)
        @php $badge = ['processed' => 'low', 'failed' => 'high'][$e->status] ?? 'medium'; @endphp
        <tr>
          <td>{{ $e->received_at?->diffForHumans() }}</td>
          <td>{{ ucfirst($e->source) }}</td>
          <td>{{ $e->event_type }}</td>
          <td>{{ \Illuminate\Support\Str::limit($e->external_id, 18) }}</td>
          <td><span class="badge {{ $badge }}">{{ ucfirst($e->status) }}</span></td>
          <td>{{ $e->attempts }}</td>
          <td style="white-space:normal;max-width:240px;color:#b30d23">{{ $e->error_message }}</td>
          <td>
            @if($e->status === 'failed')
              <form method="POST" action="{{ route('integrations.retry', $e) }}">@csrf<button class="select ok" type="submit">Retry</button></form>
            @else — @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="8" style="text-align:center;color:#8d8890;padding:24px">No webhook events yet. Try "Send test order".</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</article>

@endsection