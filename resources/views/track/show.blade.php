@extends('layouts.guest')

@section('title', 'Track your parcel')

@section('content')
<article class="card" style="max-width:520px;margin:0 auto">

@if($state === 'invalid')
  <h1 class="auth-title">Link not <em>found</em></h1>
  <p class="auth-sub">This tracking link is invalid. Please check the message you received.</p>

@elseif($state === 'expired')
  <h1 class="auth-title">Link <em>expired</em></h1>
  <p class="auth-sub">This tracking link is no longer valid. Please contact the store for an update.</p>

@else
  <div class="eyebrow">{{ $order->store->name }}</div>
  <h1 class="auth-title" style="font-size:24px">{{ $headline }}</h1>
  <p class="auth-sub">
    {{ $order->order_number }} · {{ $shipment->courier->name ?? 'Courier' }} · {{ $shipment->tracking_number }}
  </p>

  @if($index !== null)
    <div class="track-steps">
      @foreach($steps as $key => $label)
        @php $i = $loop->index; @endphp
        <div class="ts {{ $i < $index || ($i == $index && $shipment->status === 'delivered') ? 'done' : ($i == $index ? ($shipment->status === 'failed_attempt' ? 'bad' : 'now') : '') }}">
          <span></span><small>{{ $label }}</small>
        </div>
      @endforeach
    </div>
  @endif

  @if($shipment->status === 'failed_attempt')
    <div class="flash" style="background:#ffe6ea;border-color:#fcdbe1;color:#b30d23">
      Reason: {{ ucfirst(str_replace('_', ' ', $shipment->failure_reason)) }}.
    </div>
  @endif

  @if($canFix)
    <form method="POST" action="{{ route('track.recover', $token) }}" style="margin-bottom:14px">
      @csrf
      <button class="btn primary" style="width:100%;justify-content:center" type="submit">Fix address or reschedule delivery</button>
    </form>
  @endif

  <div class="verify-box">
    <b>Your order</b>
    @foreach($order->items as $i)
      <div class="factor"><span>{{ $i->name }} × {{ $i->quantity }}</span></div>
    @endforeach
    @if($order->payment_method === 'cod')
      <div class="factor"><span>Pay on delivery</span><b>{{ $order->currency }} {{ number_format($order->cod_amount) }}</b></div>
    @endif
    @if($order->shipping_city)<div class="factor"><span>Delivery city</span><b>{{ $order->shipping_city }}</b></div>@endif
  </div>

  <h3 style="font-size:13px;margin:0 0 10px">Tracking history</h3>
  <div class="timeline">
    @forelse($events as $e)
      <div class="tl-item {{ $e->is_exception ? 'bad' : '' }}">
        <b>{{ ucfirst(str_replace('_', ' ', $e->status)) }}</b>
        @if($e->description)<small>{{ $e->description }}</small>@endif
        <small>{{ $e->event_time->format('M j, g:i A') }}@if($e->location) · {{ $e->location }}@endif</small>
      </div>
    @empty
      <div class="insight">No updates yet. Please check back soon.</div>
    @endforelse
  </div>
@endif

</article>
@endsection