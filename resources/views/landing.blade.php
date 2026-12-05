@extends('layouts.base', ['assets' => ['resources/css/landing.css', 'resources/js/landing.js']])

@section('title', 'jagain.id · Web Application Firewall berbasis machine learning')

@php
  // The 12 services are real features of this app; the first 6 (featured) also appear in the Layanan grid.
  $services = [
    ['icon' => 'database', 'title' => 'Deteksi SQL Injection', 'desc' => 'UNION, bypass login, query sisipan.'],
    ['icon' => 'code-xml', 'title' => 'Deteksi XSS', 'desc' => 'Skrip, event handler, URL javascript.'],
    ['icon' => 'folder-tree', 'title' => 'Deteksi Path Traversal', 'desc' => 'Memblokir ../ dan berkas sistem.'],
    ['icon' => 'plug', 'title' => 'Middleware siap pakai', 'desc' => 'Laravel, PHP, Express, dan Flask.'],
    ['icon' => 'scroll-text', 'title' => 'Log forensik', 'desc' => 'Filter dan ekspor CSV per kejadian.'],
    ['icon' => 'refresh-cw', 'title' => 'Latih ulang model', 'desc' => 'Tambah CSV, latih dari dashboard.'],
    ['icon' => 'scan-search', 'title' => 'Inspeksi HTTP request', 'desc' => 'Path, query, dan body sekaligus.'],
    ['icon' => 'life-buoy', 'title' => 'Cadangan heuristik', 'desc' => 'Regex cadangan saat model offline.'],
    ['icon' => 'chart-column', 'title' => 'Ringkasan trafik', 'desc' => 'Grafik 7 hari dan jenis serangan.'],
    ['icon' => 'key-round', 'title' => 'API key per website', 'desc' => 'Kunci per website, bisa dicabut.'],
    ['icon' => 'upload', 'title' => 'Manajemen dataset', 'desc' => 'Unggah dan pratinjau data latih.'],
    ['icon' => 'users', 'title' => 'Akses berbasis peran', 'desc' => 'Admin mengelola sistem, pengguna memantau website sendiri.'],
  ];
  $nav = [
    ['id' => 'beranda', 'label' => 'Beranda', 'icon' => 'house'],
    ['id' => 'tentang', 'label' => 'Tentang', 'icon' => 'info'],
    ['id' => 'layanan', 'label' => 'Layanan', 'icon' => 'layout-grid', 'mega' => true],
    ['id' => 'proyek', 'label' => 'Proyek', 'icon' => 'folder-kanban'],
    ['id' => 'kontak', 'label' => 'Kontak', 'icon' => 'mail'],
  ];
  // Default placeholders when no real projects have been added from the dashboard yet.
  $placeholderProjects = [
    ['thumb' => '#d6efe3', 'icon' => 'globe'],
    ['thumb' => '#fbd9c8', 'icon' => 'shield-check'],
    ['thumb' => '#cfe3f5', 'icon' => 'plug'],
    ['thumb' => '#dcefc6', 'icon' => 'chart-column'],
  ];
  $hasRealProjects = !empty($projects);
  $hasRealTestimonials = !empty($testimonials);
  $s = $metrics['scores'] ?? null;
  $d = $metrics['dataset'] ?? null;
  $m = $metrics['model'] ?? null;
  $pct = fn ($n) => number_format((float) $n, 2, ',', '.') . '%';
  $startUrl = auth()->check() ? route('dashboard') : route('login');
@endphp

@push('head')
  <script>document.documentElement.classList.add('lp-js');</script>
  {{-- Intro: sekali per sesi (sessionStorage), tidak tampil dengan reduced-motion atau tanpa storage. --}}
  <script>
    (function () {
      try {
        if (sessionStorage.getItem('jagain_intro_seen')) return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        document.documentElement.classList.add('lp-intro-on', 'lp-intro-hold');
      } catch (e) {}
    })();
  </script>
  <link rel="preload" href="{{ asset('fonts/inter-700.woff2') }}" as="font" type="font/woff2" crossorigin>
  {{-- CSS kritis inline: latar gelap dan overlay sudah benar sebelum stylesheet/JS siap (tidak ada kilatan abu-abu). --}}
  <style>
    @font-face { font-family: 'Inter Intro'; font-weight: 700; font-style: normal; font-display: block; src: url('{{ asset('fonts/inter-700.woff2') }}') format('woff2'); }
    .lp-intro { display: none; }
    html.lp-intro-on { background: radial-gradient(circle at 50% 35%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%) #030908; background-attachment: fixed; }
    html.lp-intro-on body { overflow: hidden; }
    html.lp-intro-on .lp-intro {
      position: fixed; inset: 0; z-index: 1000; display: flex; align-items: center; justify-content: center; overflow: hidden; cursor: pointer;
      background: radial-gradient(circle at 50% 35%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%) #030908;
    }
    .lp-intro-stage { --shield: clamp(120px, 12vw, 180px); position: relative; flex: none; width: calc(var(--shield) * 5); aspect-ratio: 800 / 420; }
    .lp-intro-svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .lp-intro-logo { position: absolute; left: 40%; top: 21.43%; width: 20%; height: auto; overflow: visible; opacity: 0; }
    .lp-intro-lock {
      position: absolute; left: 50%; top: calc(58% + 12px); transform: translateX(-50%); width: max-content; text-align: center; opacity: 0;
      font-family: 'Inter Intro', system-ui, sans-serif; font-weight: 700; color: #fff;
    }
    .lp-intro-name { display: block; font-size: calc(var(--shield) * .22); line-height: 1.1; letter-spacing: -.02em; }
    .lp-intro-name span { color: #a8f0dc; }
    .lp-intro-sub { display: block; margin-top: 8px; font-size: 12.5px; letter-spacing: .18em; text-transform: uppercase; color: rgb(168 240 220 / .75); }
    /* konten landing sudah dirender di bawah overlay tetapi disembunyikan sampai wipe dimulai */
    html.lp-intro-hold main, html.lp-intro-hold footer, html.lp-intro-hold .lp-skip { visibility: hidden; }
    html.lp-intro-hold .lp-nav { animation: none; opacity: 0; visibility: hidden; }
    html.lp-intro-hold .lp-hero-inner > * { opacity: 0 !important; transform: translateY(18px) !important; transition: none !important; }
  </style>
@endpush

@section('body-class', 'lp')

@section('body')
<div class="lp-intro" id="lp-intro" aria-hidden="true">
  <div class="lp-intro-stage">
    <svg class="lp-intro-svg" viewBox="0 0 800 420" xmlns="http://www.w3.org/2000/svg" focusable="false">
      <text id="in-word" x="400" y="230" text-anchor="middle" font-family="'Inter Intro', system-ui, sans-serif" font-weight="700" font-size="72" letter-spacing="-2"></text>
      <line id="in-l1" stroke-linecap="round" opacity="0"/>
      <line id="in-l2" stroke-linecap="round" opacity="0"/>
      <circle id="in-d1" r="6.5" opacity="0"/>
      <circle id="in-d2" r="6.5" opacity="0"/>
    </svg>
    {{-- perisai memakai komponen logo yang sama dengan halaman login/welcome --}}
    @include('partials.jagain-logo', ['class' => 'lp-intro-logo', 'slashes' => false])
    <div class="lp-intro-lock" id="in-lock">
      <span class="lp-intro-name">jagain<span>.id</span></span>
      <span class="lp-intro-sub">Web Application Firewall</span>
    </div>
  </div>
</div>
<a class="lp-skip" href="#main">Langsung ke konten</a>

{{-- ═══ Glass navbar ═══ --}}
<header class="lp-nav" id="lp-nav">
  <div class="lp-nav-bar">
    <a href="#beranda" class="lp-brand" aria-label="jagain.id, ke beranda">
      <span class="lp-logo" aria-hidden="true">
        <svg viewBox="0 0 54 54" fill="none"><path d="M22 12 12 42M42 12 32 42" stroke="currentColor" stroke-width="6" stroke-linecap="round"/></svg>
      </span>
      <span class="lp-brand-name">jagain.id</span>
    </a>

    <nav class="lp-menu" aria-label="Navigasi utama">
      <ul>
        @foreach ($nav as $item)
          <li>
            @isset($item['mega'])
              <button type="button" class="lp-link" data-section="{{ $item['id'] }}" data-mega-toggle aria-expanded="false" aria-controls="lp-panel">
                <i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}<i data-lucide="chevron-down" class="lp-chev" aria-hidden="true"></i>
              </button>
            @else
              <a href="#{{ $item['id'] }}" class="lp-link" data-section="{{ $item['id'] }}">
                <i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}
              </a>
            @endisset
          </li>
        @endforeach
      </ul>
    </nav>

    <a href="{{ $startUrl }}" class="lp-cta">Mulai sekarang <span aria-hidden="true">→</span></a>

    <button type="button" class="lp-burger" data-mega-toggle aria-expanded="false" aria-controls="lp-panel" aria-label="Buka menu">
      <i data-lucide="menu" class="lp-burger-open" aria-hidden="true"></i>
      <i data-lucide="x" class="lp-burger-close" aria-hidden="true"></i>
    </button>
  </div>

  <div class="lp-panel" id="lp-panel" inert>
    <div class="lp-panel-inner">
     <div class="lp-panel-content">
      <ul class="lp-panel-links" aria-label="Halaman">
        @foreach ($nav as $item)
          @unless (isset($item['mega']))
            <li><a href="#{{ $item['id'] }}" class="lp-link" data-section="{{ $item['id'] }}" data-panel-close><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}</a></li>
          @endunless
        @endforeach
        <li><a href="{{ $startUrl }}" class="lp-link" data-panel-close><i data-lucide="log-in" aria-hidden="true"></i>Mulai sekarang</a></li>
      </ul>
      <p class="lp-panel-title">Layanan kami</p>
      <ul class="lp-mega">
        @foreach ($services as $svc)
          <li>
            <a href="#layanan" class="lp-mega-item" data-panel-close>
              <span class="lp-mega-icon" aria-hidden="true"><i data-lucide="{{ $svc['icon'] }}"></i></span>
              <span class="lp-mega-text">
                <span class="lp-mega-name">{{ $svc['title'] }}</span>
                <span class="lp-mega-desc">{{ $svc['desc'] }}</span>
              </span>
            </a>
          </li>
        @endforeach
      </ul>
     </div>
    </div>
  </div>
</header>

<main id="main">
  {{-- ═══ 1. Hero ═══ --}}
  <section id="beranda" class="lp-hero" aria-labelledby="hero-title">
    <div class="lp-glow lp-glow-green" aria-hidden="true"></div>
    <div class="lp-glow lp-glow-orange" aria-hidden="true"></div>
    <div class="lp-wrap lp-hero-inner">
      <p class="lp-tag reveal"><span class="lp-tag-dot" aria-hidden="true"></span>Web Application Firewall berbasis machine learning</p>
      <h1 id="hero-title" class="lp-h1 reveal">Hentikan serangan web <span class="lp-hl">sebelum menyentuh aplikasi Anda</span></h1>
      <p class="lp-lead reveal">
        jagain.id memeriksa setiap request yang membawa input dengan model TF-IDF dan Random Forest,
        lalu memblokir SQL Injection, XSS, dan Path Traversal secara otomatis.
      </p>
      <div class="lp-actions reveal">
        <a href="{{ $startUrl }}" class="lp-btn lp-btn-mint">Mulai sekarang <i data-lucide="arrow-right" aria-hidden="true"></i></a>
        <a href="#tentang" class="lp-btn lp-btn-ghost">Lihat cara kerja</a>
      </div>

      @if ($s && $d)
        <ul class="lp-stats" aria-label="Hasil evaluasi model">
          <li class="lp-stat reveal">
            <span class="lp-stat-value" data-count="{{ $s['accuracy'] }}" data-decimals="2" data-suffix="%">{{ $pct($s['accuracy']) }}</span>
            <span class="lp-stat-label">Akurasi pada data uji</span>
          </li>
          <li class="lp-stat reveal">
            <span class="lp-stat-value" data-count="{{ $s['recall'] }}" data-decimals="2" data-suffix="%">{{ $pct($s['recall']) }}</span>
            <span class="lp-stat-label">Serangan yang tertangkap (recall)</span>
          </li>
          <li class="lp-stat reveal">
            <span class="lp-stat-value" data-count="{{ $d['clean_rows'] }}" data-decimals="0">{{ number_format($d['clean_rows'], 0, ',', '.') }}</span>
            <span class="lp-stat-label">Baris data latih dan uji</span>
          </li>
        </ul>
      @endif
    </div>
  </section>

  {{-- ═══ 2. Tentang ═══ --}}
  <section id="tentang" class="lp-section" aria-labelledby="about-title">
    <div class="lp-wrap lp-about">
      {{-- Simulasi cara kerja; teks dan skenario diisi oleh resources/js/sim.js (objek SCENARIOS). --}}
      <div class="lp-about-visual lp-sim reveal" id="lp-sim" role="group" aria-label="Simulasi cara kerja jagain.id (contoh ilustrasi)">
        <div class="lp-about-glow"></div>

        <div class="sim-bar">
          <div class="sim-tabs" id="sim-tabs"></div>
          <button type="button" class="sim-play" id="sim-play" aria-pressed="false" aria-label="Jeda simulasi">
            <i data-lucide="pause" class="sim-ic-pause" aria-hidden="true"></i>
            <i data-lucide="play" class="sim-ic-play" aria-hidden="true"></i>
          </button>
        </div>

        <div class="sim-stage" id="sim-stage">
          <svg class="sim-lines" id="sim-lines" aria-hidden="true"></svg>
          <div class="sim-row">
            <div class="sim-node" id="sim-visitor">
              <span class="sim-node-name"><i data-lucide="monitor" aria-hidden="true"></i>Pengunjung</span>
              <span class="sim-lane"></span>
              <span class="sim-node-sub"></span>
            </div>
            <div class="sim-node" id="sim-mw">
              <span class="sim-node-name"><i data-lucide="shield-check" aria-hidden="true"></i>Middleware</span>
              <span class="sim-lane"></span>
              <span class="sim-node-sub" id="sim-mw-sub"></span>
            </div>
            <div class="sim-node" id="sim-site">
              <span class="sim-node-name"><i data-lucide="server" aria-hidden="true"></i>Website Anda</span>
              <span class="sim-lane"></span>
              <span class="sim-node-sub" id="sim-site-sub"></span>
            </div>
          </div>

          <div class="sim-ai" id="sim-ai">
            <div class="sim-ai-head">
              <div>
                <p class="sim-ai-title"><i data-lucide="cpu" aria-hidden="true"></i>jagain.id</p>
                <p class="sim-ai-meta">RandomForest · 100 pohon · 5.000 fitur TF-IDF</p>
              </div>
              <span class="sim-pill" id="sim-status">siap</span>
            </div>
            <div class="sim-chips" id="sim-chips">
              <span class="sim-chip" data-chip="url">URL</span>
              <span class="sim-chip" data-chip="query">Query</span>
              <span class="sim-chip" data-chip="body">Body</span>
            </div>
            <div class="sim-ai-body">
              <div class="sim-dots" id="sim-dots"></div>
              <div class="sim-score">
                <p class="sim-votes" id="sim-votes">Suara pohon: 0 aman · 0 bahaya</p>
                <p class="sim-risk"><span id="sim-risk">0%</span><span class="sim-risk-label">skor risiko</span></p>
                <div class="sim-bar-score"><span id="sim-risk-bar"></span></div>
              </div>
            </div>
          </div>
        </div>

        <div class="sim-steps">
          <div class="sim-step-bars" id="sim-step-bars"><span></span><span></span><span></span><span></span><span></span></div>
          <p class="sim-caption" id="sim-caption" aria-live="polite"></p>
        </div>

        <div class="sim-log">
          <div class="sim-log-head"><span>Log forensik</span><span class="sim-log-note">contoh ilustrasi</span></div>
          <ul id="sim-log-list"></ul>
        </div>
      </div>
      <div>
        <p class="lp-eyebrow reveal">Tentang jagain.id</p>
        <h2 id="about-title" class="lp-h2 reveal">Lapisan pengaman di depan website Anda</h2>
        <p class="lp-text reveal">
          Middleware kecil di website Anda mengirim salinan URL, query, dan body ke jagain.id.
          @if ($m)
            Model {{ $m['classifier'] }} dengan {{ $m['n_estimators'] }} pohon dan {{ number_format($m['vocabulary_size'], 0, ',', '.') }} fitur TF-IDF
          @else
            Model Random Forest
          @endif
          memutuskan apakah request itu aman, lalu website meneruskan atau menolaknya dengan HTTP 403.
        </p>
        <ul class="lp-checks">
          <li class="reveal"><i data-lucide="check" aria-hidden="true"></i>Tetap berjalan dengan aturan heuristik saat model AI offline</li>
          <li class="reveal"><i data-lucide="check" aria-hidden="true"></i>Log forensik lengkap untuk menelusuri setiap insiden</li>
          <li class="reveal"><i data-lucide="check" aria-hidden="true"></i>Model bisa dilatih ulang dengan dataset Anda sendiri</li>
        </ul>
        <a href="#layanan" class="lp-btn lp-btn-green reveal">Lihat layanan <i data-lucide="arrow-right" aria-hidden="true"></i></a>
      </div>
    </div>
  </section>

  {{-- ═══ 3. Layanan ═══ --}}
  <section id="layanan" class="lp-section" aria-labelledby="services-title">
    <div class="lp-wrap">
      <div class="lp-head">
        <p class="lp-eyebrow reveal">Layanan</p>
        <h2 id="services-title" class="lp-h2 reveal">Semua yang dibutuhkan untuk menjaga input pengguna</h2>
        <p class="lp-text reveal">Enam kemampuan utama. Daftar lengkapnya ada di menu Layanan di atas.</p>
      </div>
      <ul class="lp-grid lp-grid-3">
        @foreach (array_slice($services, 0, 6) as $svc)
          <li class="lp-card lp-card-lift reveal">
            <span class="lp-icon-box" aria-hidden="true"><i data-lucide="{{ $svc['icon'] }}"></i></span>
            <h3 class="lp-h3">{{ $svc['title'] }}</h3>
            <p class="lp-text-sm">{{ $svc['desc'] }}</p>
          </li>
        @endforeach
      </ul>
    </div>
  </section>

  {{-- ═══ 4. Proyek ═══ --}}
  <section id="proyek" class="lp-section" aria-labelledby="projects-title">
    <div class="lp-wrap">
      <div class="lp-head">
        <p class="lp-eyebrow reveal">Proyek</p>
        <h2 id="projects-title" class="lp-h2 reveal">Website yang dilindungi jagain.id</h2>
        <p class="lp-text reveal">
          @if ($hasRealProjects)
            Daftar website dan aplikasi yang diproteksi oleh middleware jagain.id.
          @else
            Bagian ini masih berisi contoh. Kelola daftar proyek dari menu Kelola beranda di dashboard.
          @endif
        </p>
      </div>
      <ul class="lp-grid lp-grid-4">
        @if ($hasRealProjects)
          @foreach ($projects as $p)
            <li class="lp-card lp-card-lift lp-project reveal">
              <div class="lp-thumb" style="--thumb: {{ $p['thumb'] ?? '#d6efe3' }}" aria-hidden="true"><i data-lucide="{{ $p['icon'] ?? 'globe' }}"></i></div>
              <div class="lp-project-body">
                <h3 class="lp-h3">{{ $p['name'] }}</h3>
                <p class="lp-text-sm">{{ $p['category'] }} · {{ $p['year'] }}</p>
              </div>
            </li>
          @endforeach
        @else
          @foreach ($placeholderProjects as $i => $p)
            <li class="lp-card lp-card-lift lp-project reveal">
              <div class="lp-thumb" style="--thumb: {{ $p['thumb'] }}" aria-hidden="true"><i data-lucide="{{ $p['icon'] }}"></i></div>
              <div class="lp-project-body">
                <span class="lp-ph">Contoh</span>
                <h3 class="lp-h3">[Nama proyek {{ $i + 1 }}]</h3>
                <p class="lp-text-sm">[Kategori] · [Tahun]</p>
              </div>
            </li>
          @endforeach
        @endif
      </ul>
    </div>
  </section>

  {{-- ═══ 5. Testimoni ═══ --}}
  <section class="lp-section" aria-labelledby="testimonial-title">
    <div class="lp-wrap">
      <h2 id="testimonial-title" class="lp-sr">Testimoni</h2>
      @if ($hasRealTestimonials)
        <div class="lp-grid {{ count($testimonials) > 1 ? 'lp-grid-2' : '' }}">
          @foreach ($testimonials as $t)
            <figure class="lp-quote reveal">
              <i data-lucide="quote" class="lp-quote-icon" aria-hidden="true"></i>
              <blockquote>
                <p>{{ $t['quote'] }}</p>
              </blockquote>
              <figcaption><strong>{{ $t['name'] }}</strong><span>{{ $t['role'] }}</span></figcaption>
            </figure>
          @endforeach
        </div>
      @else
        <figure class="lp-quote reveal">
          <i data-lucide="quote" class="lp-quote-icon" aria-hidden="true"></i>
          <span class="lp-ph lp-ph-dark">Contoh testimoni</span>
          <blockquote>
            <p>[Tulis testimoni nyata dari pengguna jagain.id lewat menu Kelola beranda di dashboard.]</p>
          </blockquote>
          <figcaption><strong>[Nama]</strong><span>[Jabatan, Organisasi]</span></figcaption>
        </figure>
      @endif
    </div>
  </section>

  {{-- ═══ 6. Kontak ═══ --}}
  <section id="kontak" class="lp-section" aria-labelledby="contact-title">
    <div class="lp-wrap lp-contact">
      <div>
        <p class="lp-eyebrow reveal">Kontak</p>
        <h2 id="contact-title" class="lp-h2 reveal">Ingin memasang jagain.id?</h2>
        <p class="lp-text reveal">Ceritakan website yang ingin Anda lindungi. Kami akan membalas lewat email.</p>
        <ul class="lp-contact-info">
          <li class="reveal">
            <span class="lp-icon-box" aria-hidden="true"><i data-lucide="mail"></i></span>
            <span><span class="lp-info-label">Email</span>
              @if ($contact['email'])
                <a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a>
              @else
                <span>[email bisnis Anda]</span>
              @endif
            </span>
          </li>
          @if (!empty($contact['phone']))
            <li class="reveal">
              <span class="lp-icon-box" aria-hidden="true"><i data-lucide="globe"></i></span>
              <span><span class="lp-info-label">Telepon / WhatsApp</span><span>{{ $contact['phone'] }}</span></span>
            </li>
          @endif
          <li class="reveal">
            <span class="lp-icon-box" aria-hidden="true"><i data-lucide="map-pin"></i></span>
            <span><span class="lp-info-label">Lokasi</span><span>{{ $contact['location'] ?: '[Kota, Indonesia]' }}</span></span>
          </li>
        </ul>
      </div>

      <form class="lp-card lp-form reveal" id="contact-form" action="{{ route('contact.store') }}" method="POST" novalidate>
        @csrf
        @if (session('contact_status'))
          <p class="lp-form-ok" role="status">{{ session('contact_status') }}</p>
        @endif
        <div class="lp-field">
          <label for="c-name">Nama</label>
          <input id="c-name" name="name" type="text" autocomplete="name" maxlength="100" required value="{{ old('name') }}" aria-describedby="c-name-err">
          <p class="lp-err" id="c-name-err">@error('name'){{ $message }}@enderror</p>
        </div>
        <div class="lp-field">
          <label for="c-email">Email</label>
          <input id="c-email" name="email" type="email" autocomplete="email" maxlength="150" required value="{{ old('email') }}" aria-describedby="c-email-err">
          <p class="lp-err" id="c-email-err">@error('email'){{ $message }}@enderror</p>
        </div>
        <div class="lp-field">
          <label for="c-message">Pesan</label>
          <textarea id="c-message" name="message" rows="5" minlength="10" maxlength="2000" required aria-describedby="c-message-err">{{ old('message') }}</textarea>
          <p class="lp-err" id="c-message-err">@error('message'){{ $message }}@enderror</p>
        </div>
        <button type="submit" class="lp-btn lp-btn-green">Kirim pesan <i data-lucide="send" aria-hidden="true"></i></button>
        <p class="lp-form-status" id="contact-status" role="status" aria-live="polite"></p>
      </form>
    </div>
  </section>

  {{-- ═══ 7. CTA band ═══ --}}
  <section class="lp-band" aria-labelledby="band-title">
    <div class="lp-wrap lp-band-inner reveal">
      <h2 id="band-title" class="lp-h2">Siap melindungi website Anda?</h2>
      <p>Masuk ke dashboard untuk membuat API key dan memasang middleware dalam beberapa menit.</p>
      <a href="{{ $startUrl }}" class="lp-btn lp-btn-mint">Mulai sekarang <i data-lucide="arrow-right" aria-hidden="true"></i></a>
    </div>
  </section>
</main>

<footer class="lp-footer">
  <div class="lp-wrap lp-footer-inner">
    <span>© {{ date('Y') }} jagain.id</span>
    <nav aria-label="Tautan footer">
      <a href="#layanan">Layanan</a>
      <a href="#kontak">Kontak</a>
      <a href="{{ route('login') }}">Masuk</a>
    </nav>
  </div>
</footer>
@endsection
