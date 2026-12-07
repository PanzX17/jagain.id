@extends('layouts.base', ['assets' => ['resources/css/auth.css', 'resources/js/auth.js']])

@section('title', 'Masuk · jagain.id')

@php
  $errorKey = $errors->has('password') && !$errors->has('email') ? 'password' : 'email';
@endphp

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
  <a href="{{ route('landing') }}" class="au-back"><i data-lucide="arrow-left" aria-hidden="true"></i>Kembali ke beranda</a>
  <div class="au-wrap">
    <div class="au-brand">
      @include('partials.jagain-logo', ['class' => 'au-logo'])
      <span class="au-brand-name">jagain<span>.id</span></span>
    </div>

    <div class="au-card" id="au-card">
      <h1 class="au-title au-i" style="--i:0">Masuk</h1>
      <p class="au-lead au-i" style="--i:1">Masuk untuk memantau website Anda.</p>

      @if (session('info'))
        <div role="status" class="au-alert au-info au-i" style="--i:2; margin-top:18px">{{ session('info') }}</div>
      @endif

      <form id="login-form" action="{{ route('login.submit') }}" method="POST" class="au-form" novalidate>
        @csrf
        <div class="au-i" style="--i:2">
          <label for="email" class="au-label">Email</label>
          <input id="email" name="email" type="email" class="au-input" value="{{ old('email') }}"
            autocomplete="username" required autofocus>
        </div>

        <div class="au-i" style="--i:3">
          <label for="password" class="au-label">Kata sandi</label>
          <div class="au-pw">
            <input id="password" name="password" type="password" class="au-input" autocomplete="current-password" required>
            <button type="button" class="au-eye" data-toggle-password
              aria-label="Tampilkan kata sandi" aria-pressed="false">
              <i data-lucide="eye" aria-hidden="true"></i>
            </button>
          </div>
        </div>

        @if ($errors->any())
          <div role="alert" id="au-error" class="au-alert" data-auth-error="{{ $errorKey }}">
            <i data-lucide="circle-alert" aria-hidden="true"></i>
            <span>{{ $errors->first() }}</span>
          </div>
        @endif

        <label class="au-remember au-i" style="--i:4">
          <input type="checkbox" name="remember">
          Ingat saya di perangkat ini
        </label>

        <button type="submit" id="au-submit" class="au-submit au-i" style="--i:5" aria-busy="false">
          <span class="au-spin" aria-hidden="true"></span>
          <span>Masuk</span>
        </button>
      </form>

      @include('partials.google-button')

      <p class="au-lead au-i" style="--i:6; margin-top:18px">Belum punya akun? <a href="{{ route('register') }}" style="color:var(--mint); font-weight:600">Daftar</a></p>
    </div>

    @if ($demoAccounts->isNotEmpty())
      <section class="au-demo" aria-labelledby="demo-title">
        <h2 id="demo-title">Akun demo</h2>
        <p>
          Hanya tampil di mode pengembangan. Kata sandi semua akun: <code>password123</code>.
          Pilih akun untuk mengisi formulir.
        </p>
        <ul>
          @foreach ($demoAccounts as $acc)
            <li>
              <button type="button" data-demo-email="{{ $acc->email }}">
                <strong>{{ $roles[$acc->role] ?? $acc->role }}</strong>
                <span>{{ $acc->email }}</span>
              </button>
            </li>
          @endforeach
        </ul>
      </section>
    @endif
  </div>
</main>
@endsection
