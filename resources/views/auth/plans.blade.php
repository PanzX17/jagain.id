@extends('layouts.base', ['assets' => ['resources/css/auth.css', 'resources/js/auth.js']])

@section('title', 'Paket · jagain.id')
@section('body-class', 'au-body')

@section('body')
<main class="au">
  <div class="au-wrap">
    <div class="au-brand">
      @include('partials.jagain-logo', ['class' => 'au-logo'])
      <span class="au-brand-name">jagain<span>.id</span></span>
    </div>

    <div class="au-card" id="au-card">
      <h1 class="au-title au-i" style="--i:0">Pilih paket</h1>
      <p class="au-lead au-i" style="--i:1">Simulasi: tidak ada pembayaran sungguhan.</p>

      <div class="au-form">
        @foreach ($plans as $key => $p)
          <div class="au-plan au-i" style="--i:{{ $loop->index + 2 }}">
            <span><strong>{{ $p['label'] }}</strong> {{ $p['sites'] }} website<br><span class="au-price">${{ $p['price'] }}/bulan</span></span>
            @if ($key === $current)
              <span class="au-price">Paket Anda</span>
            @elseif ($p['price'] === 0)
              <form action="{{ route('plans.choose', $key) }}" method="POST">@csrf<button type="submit" class="au-pick">Pilih</button></form>
            @else
              <a href="{{ route('plans.checkout', $key) }}" class="au-pick">Pilih</a>
            @endif
          </div>
        @endforeach
      </div>

      <p class="au-lead au-i" style="--i:5; margin-top:18px">@if ($current)<a href="{{ route('dashboard') }}" style="color:var(--mint); font-weight:600">Kembali ke dashboard</a>@endif</p>
      @unless ($current)
        <form action="{{ route('logout') }}" method="POST" class="au-i" style="--i:5">@csrf<button type="submit" class="au-pick">Keluar</button></form>
      @endunless
    </div>
  </div>
</main>
@endsection
