@extends('layouts.base', ['assets' => ['resources/css/auth.css', 'resources/js/auth.js']])

@section('title', 'Paket · jagain.id')
@section('body-class', 'au-body pr-body')

@php
  // Nama, harga, dan batas website dari config/waf.php. Fitur hanya yang benar-benar ada di aplikasi.
  $descriptions = [
    'free' => 'Untuk mencoba perlindungan pada satu website.',
    'pro' => 'Untuk memantau beberapa website sekaligus.',
    'business' => 'Untuk tim atau agensi dengan banyak website.',
  ];
@endphp

@section('body')
<main class="pr">
  <h1 class="pr-title">Choose your Plan</h1>
  <p class="pr-sub">Discover the perfect plan tailored just for you.</p>
  <p class="pr-note">Simulasi: tidak ada pembayaran sungguhan.</p>

  <div class="pr-grid">
    @foreach ($plans as $key => $p)
      @php $hot = $key === 'pro'; @endphp
      <section class="pr-card {{ $hot ? 'pr-card-hot' : '' }}" aria-labelledby="plan-{{ $key }}">
        @if ($hot)<span class="pr-badge">MOST POPULAR</span>@endif
        <h2 id="plan-{{ $key }}" class="pr-name">{{ $p['label'] }}</h2>
        <p class="pr-billing">Billed monthly</p>
        <p class="pr-cost"><span>${{ $p['price'] }}</span> / month</p>
        <p class="pr-desc">{{ $descriptions[$key] ?? '' }}</p>
        <ul class="pr-features">
          @foreach ([$p['sites'] . ' website terhubung (batas langsung berlaku)', 'Deteksi SQL injection, XSS, dan path traversal', 'Pemantauan realtime di dashboard', 'Log forensik website Anda'] as $feature)
            <li>
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>
              <span>{{ $feature }}</span>
            </li>
          @endforeach
        </ul>

        @php $btn = 'pr-btn ' . ($hot ? 'pr-btn-solid' : 'pr-btn-line'); @endphp
        <div class="pr-action">
          @if ($key === $current)
            <span class="pr-btn pr-btn-current">Paket Anda</span>
          @elseif ($p['price'] === 0)
            <form action="{{ route('plans.choose', $key) }}" method="POST">@csrf<button type="submit" class="{{ $btn }}" aria-describedby="plan-{{ $key }}">Get it now</button></form>
          @else
            <a href="{{ route('plans.checkout', $key) }}" class="{{ $btn }}" aria-describedby="plan-{{ $key }}">Get it now</a>
          @endif
        </div>
      </section>
    @endforeach
  </div>

  <div class="pr-foot">
    @if ($current)
      <a href="{{ route('dashboard') }}">Kembali ke dashboard</a>
    @else
      <form action="{{ route('logout') }}" method="POST">@csrf<button type="submit">Keluar</button></form>
    @endif
  </div>
</main>
@endsection
