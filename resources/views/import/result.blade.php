@extends('layouts.app')

@section('title', 'Import result')
@section('crumb', 'Import orders')

@section('content')

<section class="welcome">
  <div>
    <h1>Import <em>result</em></h1>
    <p>{{ $created }} created, {{ $updated }} updated, {{ count($errors) }} row(s) with problems.</p>
  </div>
  <div class="welcome-actions">
    <a class="btn" href="{{ route('import') }}">Import another file</a>
    <a class="btn primary" href="{{ route('orders') }}">View orders</a>
  </div>
</section>

@if(count($errors))
<article class="card" style="margin-bottom:14px">
  <div class="card-head"><div><h3>Rows that were skipped</h3><p>Fix these in your file and import again</p></div></div>
  <div class="table-wrap"><table>
    <thead><tr><th>LINE</th><th>ORDER ID</th><th>PROBLEM</th></tr></thead>
    <tbody>
    @foreach($errors as $e)
      <tr><td>{{ $e['line'] }}</td><td>{{ $e['order'] }}</td><td style="white-space:normal;color:#b30d23">{{ $e['message'] }}</td></tr>
    @endforeach
    </tbody>
  </table></div>
</article>
@endif

<article class="card">
  <div class="card-head"><div><h3>Imported and scored</h3></div></div>
  <div class="table-wrap"><table>
    <thead><tr><th>ORDER</th><th>CUSTOMER</th><th>SCORE</th><th>LEVEL</th></tr></thead>
    <tbody>
    @forelse($results as $r)
      <tr>
        <td><b class="order-id">{{ $r['order'] }}</b></td><td>{{ $r['customer'] }}</td>
        <td>{{ $r['score'] ?? '—' }}</td>
        <td>@if($r['level'])<span class="badge {{ $r['level'] }}">{{ ucfirst($r['level']) }}</span>@else — @endif</td>
      </tr>
    @empty
      <tr><td colspan="4" style="text-align:center;color:#8d8890;padding:24px">Nothing was imported.</td></tr>
    @endforelse
    </tbody>
  </table></div>
</article>

@endsection