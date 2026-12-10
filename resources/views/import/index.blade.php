@extends('layouts.app')

@section('title', 'Import orders')
@section('crumb', 'Import orders')

@section('content')

<section class="welcome">
  <div>
    <div class="eyebrow">{{ now()->format('l, F j, Y') }}</div>
    <h1>Import <em>orders</em></h1>
    <p>Upload a CSV file. No developer needed. Every order is scored right away.</p>
  </div>
  <div class="welcome-actions"><a class="btn" href="{{ route('import.sample') }}">Download sample file</a></div>
</section>

@if($errors->any())<div class="flash" style="background:#ffe6ea;border-color:#fcdbe1;color:#b30d23">{{ $errors->first() }}</div>@endif

<section class="detail-grid">
  <article class="card">
    <div class="card-head"><div><h3>Upload CSV</h3><p>Up to {{ $max }} orders, 2 MB</p></div></div>
    <form method="POST" action="{{ route('import.store') }}" enctype="multipart/form-data">
      @csrf
      <div class="field"><input type="file" name="file" accept=".csv,text/csv" required></div>
      <button class="btn primary" type="submit">Import and score</button>
    </form>
  </article>

  <article class="card">
    <div class="card-head"><div><h3>File format</h3><p>First row must be these column names</p></div></div>
    <p style="font-size:11px;color:#6d666b;line-height:1.7;margin:0">
      <b>Required:</b> order_id, customer_name, product, quantity, price<br>
      <b>Optional:</b> {{ implode(', ', array_diff($headers, ['order_id','customer_name','product','quantity','price'])) }}<br><br>
      For an order with several products, repeat the same <b>order_id</b> on each row. Importing the same order_id again updates the order instead of creating a duplicate.
    </p>
  </article>
</section>

@endsection