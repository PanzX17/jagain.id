@extends('layouts.base', ['assets' => ['resources/css/auth.css', 'resources/js/auth.js']])

@section('title', 'Daftar · jagain.id')

@push('head')
  <link rel="preload" href="{{ asset('fonts/inter-700.woff2') }}" as="font" type="font/woff2" crossorigin>
  {{-- CSS kritis: latar sudah gelap pada HTML awal, kartu tersembunyi sampai animasi masuk mulai (tanpa kilatan putih/abu-abu). --}}
  <style>
    html { background: radial-gradient(circle at 50% 35%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%) #030908; background-attachment: fixed; color-scheme: dark; }
    body.au-body { margin: 0; background: transparent; }
    .au-card, .au-brand-name, .au-demo { opacity: 0; }
    @media (prefers-reduced-motion: reduce) { .au-card, .au-brand-name, .au-demo { opacity: 1; } }
  </style>
@endpush

@section('body-class', 'au-body')

@section('body')
<main class="au">
  <div class="au-wrap">
    <div class="au-brand">
      @include('partials.jagain-logo', ['class' => 'au-logo'])
      <span class="au-brand-name">jagain<span>.id</span></span>
    </div>

    <div class="au-card" id="au-card">
      <h1 class="au-title au-i" style="--i:0">Daftar</h1>
      <p class="au-lead au-i" style="--i:1">Buat akun untuk menghubungkan dan memantau website Anda.</p>

      <form id="login-form" action="{{ route('register.submit') }}" method="POST" class="au-form">
        @csrf
        <div class="au-i" style="--i:2">
          <label for="name" class="au-label">Nama</label>
          <input id="name" name="name" type="text" class="au-input" value="{{ old('name') }}" autocomplete="name" required maxlength="100" autofocus>
        </div>
        <div class="au-i" style="--i:3">
          <label for="email" class="au-label">Email</label>
          <input id="email" name="email" type="email" class="au-input" value="{{ old('email') }}" autocomplete="email" required>
        </div>
        <div class="au-i" style="--i:4">
          <label for="password" class="au-label">Kata sandi (minimal 8 karakter)</label>
          <input id="password" name="password" type="password" class="au-input" autocomplete="new-password" required minlength="8">
        </div>
        <div class="au-i" style="--i:5">
          <label for="password_confirmation" class="au-label">Ulangi kata sandi</label>
          <input id="password_confirmation" name="password_confirmation" type="password" class="au-input" autocomplete="new-password" required minlength="8">
        </div>

        <fieldset class="au-plans au-i" style="--i:6">
          <legend class="au-label">Paket</legend>
          @foreach (config('waf.plans') as $key => $p)
            <label class="au-plan">
              <input type="radio" name="plan" value="{{ $key }}" @checked(old('plan', request('plan', 'free')) === $key)>
              <span><strong>{{ $p['label'] }}</strong> {{ $p['sites'] }} website</span>
              <span class="au-price">${{ $p['price'] }}/bulan</span>
            </label>
          @endforeach
          <p class="au-note">Simulasi: tidak ada pembayaran sungguhan.</p>
        </fieldset>

        @if ($errors->any())
          <div role="alert" id="au-error" class="au-alert">
            <i data-lucide="circle-alert" aria-hidden="true"></i>
            <span>{{ $errors->first() }}</span>
          </div>
        @endif

        <button type="submit" id="au-submit" class="au-submit au-i" style="--i:7" aria-busy="false">
          <span class="au-spin" aria-hidden="true"></span>
          <span>Daftar</span>
        </button>
      </form>

      @include('partials.google-button')

      <p class="au-lead au-i" style="--i:7; margin-top:18px">Sudah punya akun? <a href="{{ route('login') }}" style="color:var(--mint); font-weight:600">Masuk</a></p>
    </div>
  </div>
</main>
@endsection
