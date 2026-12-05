@extends('layouts.base', ['assets' => ['resources/css/auth.css', 'resources/js/auth.js']])

@section('title', 'Pembayaran simulasi · jagain.id')
@section('body-class', 'au-body')

@section('body')
<main class="au">
  <div class="au-wrap">
    <div class="au-brand">
      @include('partials.jagain-logo', ['class' => 'au-logo'])
      <span class="au-brand-name">jagain<span>.id</span></span>
    </div>

    <div class="au-card" id="au-card">
      <h1 class="au-title au-i" style="--i:0">Pembayaran simulasi</h1>
      <p class="au-alert au-info au-i" style="--i:1; margin-top:18px">Ini hanya simulasi. Tidak ada uang yang ditarik, dan kami tidak meminta data kartu atau rekening.</p>

      <div class="au-form">
        <div class="au-plan au-i" style="--i:2">
          <span><strong>{{ $plan['label'] }}</strong> {{ $plan['sites'] }} website</span>
          <span class="au-price">${{ $plan['price'] }}/bulan</span>
        </div>
        <form action="{{ route('plans.choose', $key) }}" method="POST">
          @csrf
          <button type="submit" class="au-submit au-i" style="--i:3">Bayar (simulasi)</button>
        </form>
      </div>

      <p class="au-lead au-i" style="--i:4; margin-top:18px"><a href="{{ route('plans') }}" style="color:var(--mint); font-weight:600">Ganti paket</a></p>
    </div>
  </div>
</main>
@endsection
