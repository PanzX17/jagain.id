@extends('layouts.base')

@section('title', 'jagain.id')

@php
  $user = Auth::user();
  $allow = fn (?string $perm) => $perm === null || Gate::allows($perm);

  // Sidebar sections. Items the user may not access are not rendered; an empty group or section disappears.
  // An item with 'children' is a tree group: its own id only names the group, each child is a view.
  // 'badge' / 'alert' name a real signal that app.js fills in (no static numbers here).
  $sections = [
    ['label' => 'Utama', 'items' => [
      ['id' => 'overview', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'can' => 'logs.view'],
      ['id' => 'inspect', 'label' => 'Inspeksi trafik', 'icon' => 'scan-search', 'can' => 'scan.run'],
      ['id' => 'logs', 'label' => 'Log forensik', 'icon' => 'scroll-text', 'can' => 'logs.view', 'badge' => 'blocked24'],
    ]],
    ['label' => 'Workspace', 'items' => [
      ['id' => 'sites', 'label' => 'Hubungkan website', 'icon' => 'globe', 'can' => 'api.manage', 'children' => [
        ['id' => 'sites-keys', 'label' => 'Kelola website & API key', 'can' => 'api.manage'],
        ['id' => 'sites-guide', 'label' => 'Panduan & middleware', 'can' => 'api.manage'],
        ['id' => 'sites-reference', 'label' => 'Uji & referensi API', 'can' => 'api.manage'],
      ]],
      ['id' => 'model-ai', 'label' => 'Model AI', 'icon' => 'chart-column', 'can' => null, 'alert' => 'engine', 'children' => [
        ['id' => 'model', 'label' => 'Evaluasi & metrik', 'can' => 'model.view'],
        ['id' => 'datasets', 'label' => 'Dataset & pelatihan', 'can' => 'datasets.view'],
      ]],
      ['id' => 'landing-cms', 'label' => 'Kelola beranda', 'icon' => 'house', 'can' => 'landing.manage', 'children' => [
        ['id' => 'landing-contact', 'label' => 'Alamat, email & pesan', 'can' => 'landing.manage'],
        ['id' => 'landing-testimonials', 'label' => 'Testimoni & proyek', 'can' => 'landing.manage'],
      ]],
      ['id' => 'sitescan', 'label' => 'Uji Keamanan Website', 'icon' => 'shield-check', 'can' => 'sitescan.run'],
      ['id' => 'users', 'label' => 'Pengguna & akses', 'icon' => 'users', 'can' => 'users.view'],
    ]],
  ];
  foreach ($sections as $i => $s) {
    $items = [];
    foreach ($s['items'] as $it) {
      if (!$allow($it['can'])) continue;
      if (isset($it['children'])) {
        $it['children'] = array_values(array_filter($it['children'], fn ($c) => $allow($c['can'])));
        if ($it['children'] === []) continue;
      }
      $items[] = $it;
    }
    $sections[$i]['items'] = $items;
  }
  $sections = array_values(array_filter($sections, fn ($s) => $s['items'] !== []));
  $first = $sections[0]['items'][0];
  $defaultView = $first['children'][0]['id'] ?? $first['id'];

  // Label di samping profil: paket langganan untuk Pengguna, "Admin" untuk admin.
  $planBadge = $user->isAdmin() ? 'Admin' : $user->planInfo()['label'];
  $planKey = $user->isAdmin() ? 'admin' : ($user->plan ?: 'free');

  $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)
    ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');

  $clientRoutes = [
    'health' => route('app.health'),
    'stats' => route('app.stats'),
    'scan' => route('app.scan'),
    'inspect' => route('app.inspect'),
    'logs' => route('app.logs'),
    'logsExport' => route('app.logs.export'),
    'logsClear' => route('app.logs.clear'),
    'datasets' => route('app.datasets'),
    'datasetStore' => route('app.datasets.store'),
    // "{id}" is replaced client-side
    'datasetItem' => str_replace('0000', '{id}', route('app.datasets.update', '0000')),
    'training' => route('app.training'),
    'clients' => route('app.clients'),
    'clientItem' => str_replace('0000', '{id}', route('app.clients.update', '0000')),
    'sitescans' => route('app.sitescans'),
    'sitescanItem' => str_replace('0000', '{id}', route('app.sitescans.show', '0000')),
    'monitor' => route('app.monitor'),
    'landing' => route('app.landing'),
    'landingContact' => route('app.landing.contact'),
    'landingTestimonials' => route('app.landing.testimonials.store'),
    'landingTestimonialItem' => str_replace('0000', '{id}', route('app.landing.testimonials.destroy', '0000')),
    'landingProjects' => route('app.landing.projects.store'),
    'landingProjectItem' => str_replace('0000', '{id}', route('app.landing.projects.destroy', '0000')),
    'landingMessageItem' => str_replace('0000', '{id}', route('app.landing.messages.destroy', '0000')),
  ];
@endphp

@push('head')
  <script>
    // Before first paint: decide intro + sidebar width, so nothing jumps when app.js runs.
    (function () {
      var html = document.documentElement;
      var small = window.matchMedia('(max-width: 639.98px)').matches;
      var saved = null;
      try { saved = localStorage.getItem('jagain-sidebar'); } catch (e) {}
      html.dataset.sidebar = small || saved === 'collapsed' ? 'collapsed' : 'expanded';
      try {
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var forced = /[?&]intro=1\b/.test(location.search);
        // Penanda "baru-login" dari halaman login: dibaca dan DIHAPUS pada render pertama (refresh tidak memutar welcome lagi).
        var fresh = false;
        var flag = sessionStorage.getItem('baru-login');
        if (flag !== null) {
          sessionStorage.removeItem('baru-login');
          fresh = Date.now() - Number(flag) < 15000;
        }
        if (fresh) {
          sessionStorage.setItem('jagain-intro-seen', '1'); // welcome menggantikan intro biasa
          html.classList.add(reduced ? 'welcome-fade' : 'intro-on', ...(reduced ? [] : ['welcome-on']));
        } else if (!reduced && (forced || !sessionStorage.getItem('jagain-intro-seen'))) {
          html.classList.add('intro-on');
        }
      } catch (e) { /* no sessionStorage: skip the intro rather than replay it on every load */ }
    })();
  </script>
  <style>
    /* CSS kritis: overlay gelap sudah ada pada render pertama (tanpa kilatan dashboard sebelum wipe). */
    html.intro-on { background: #030908; }
    html.intro-on #intro { position: fixed; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center; background: radial-gradient(circle at 50% 35%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%) #030908; }
  </style>
@endpush

@section('body')
{{-- Intro, shown once per session (see initIntro in app.js). Replay: add ?intro=1 to the URL. --}}
<div id="intro" role="status" aria-label="Menyiapkan jagain.id">
  <div class="intro-stage">
    <div class="intro-particles" aria-hidden="true"></div>
    @include('partials.jagain-logo', ['class' => 'intro-logo'])
    <p class="intro-text">Menyiapkan jagain.id</p>
    <p class="welcome-text" id="welcome-text" data-name="{{ $user->name }}"></p>
    <div class="intro-bar" aria-hidden="true"><span></span></div>
  </div>
</div>

<div id="app" class="min-h-screen sm:flex"
  data-default-view="{{ $defaultView }}"
  data-routes="{{ json_encode($clientRoutes) }}">

  {{-- ── Sidebar ── --}}
  <div class="sb-shell">
    <aside id="sidebar" class="sb" aria-label="Navigasi utama">
      <button type="button" id="sb-collapse" class="sb-collapse" aria-controls="sidebar" aria-expanded="true" aria-label="Ciutkan sidebar">
        <i data-lucide="chevron-left" aria-hidden="true"></i>
      </button>

      <div class="sb-brand">
        <span class="sb-logo" aria-hidden="true">
          <svg viewBox="0 0 54 54" fill="none"><path d="M22 12 12 42M42 12 32 42" stroke="currentColor" stroke-width="6" stroke-linecap="round"/></svg>
        </span>
        <span class="sb-hide min-w-0">
          <span class="block truncate text-[15px] font-semibold leading-tight text-white">jagain.id</span>
          <span class="block truncate text-[13px] leading-tight text-white/75">Web Application Firewall</span>
        </span>
      </div>

      <div class="sb-search sb-hide" role="search">
        <i data-lucide="search" aria-hidden="true"></i>
        <label for="sb-search-input" class="sr-only">Cari menu</label>
        <input id="sb-search-input" type="search" placeholder="Cari menu" autocomplete="off" aria-describedby="sb-search-empty">
        <kbd data-shortcut-label aria-hidden="true">Ctrl K</kbd>
      </div>

      <nav class="sb-nav" aria-label="Menu">
        @foreach ($sections as $s)
          <p class="sb-section"><span class="sb-hide">{{ $s['label'] }}</span></p>
          <ul class="space-y-1">
            @foreach ($s['items'] as $item)
              @isset($item['children'])
                <li data-nav-group="{{ $item['id'] }}">
                  <button type="button" class="sb-item sb-group-btn" aria-expanded="true" aria-controls="nav-group-{{ $item['id'] }}"
                    data-tip="{{ $item['label'] }}" data-search="{{ mb_strtolower($item['label']) }}"
                    @isset($item['alert']) data-alert-key="{{ $item['alert'] }}" @endisset>
                    <span class="sb-icon"><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i></span>
                    <span class="sb-label sb-hide">{{ $item['label'] }}</span>
                    @isset($item['alert'])
                      <span class="sb-dot sb-hide" data-nav-alert="{{ $item['alert'] }}" hidden></span>
                    @endisset
                    <i data-lucide="chevron-down" class="sb-chevron sb-hide" aria-hidden="true"></i>
                  </button>
                  <ul id="nav-group-{{ $item['id'] }}" class="sb-sublist sb-hide">
                    @foreach ($item['children'] as $child)
                      <li>
                        <a href="#{{ $child['id'] }}" class="sb-sublink" data-nav="{{ $child['id'] }}" data-search="{{ mb_strtolower($child['label']) }}">
                          <span class="sb-sublabel">{{ $child['label'] }}</span>
                          <i data-lucide="chevron-right" class="sb-subarrow" aria-hidden="true"></i>
                        </a>
                      </li>
                    @endforeach
                  </ul>
                </li>
              @else
                <li>
                  <a href="#{{ $item['id'] }}" class="sb-item" data-nav="{{ $item['id'] }}" data-tip="{{ $item['label'] }}" data-search="{{ mb_strtolower($item['label']) }}"
                    @isset($item['alert']) data-alert-key="{{ $item['alert'] }}" @endisset>
                    <span class="sb-icon"><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i></span>
                    <span class="sb-label sb-hide">{{ $item['label'] }}</span>
                    @isset($item['badge'])
                      <span class="sb-badge sb-hide" data-nav-badge="{{ $item['badge'] }}" hidden></span>
                    @endisset
                    @isset($item['alert'])
                      <span class="sb-dot sb-hide" data-nav-alert="{{ $item['alert'] }}" hidden></span>
                    @endisset
                  </a>
                </li>
              @endisset
            @endforeach
          </ul>
        @endforeach
        <p id="sb-search-empty" class="sb-subempty sb-hide" hidden>Tidak ada menu yang cocok.</p>
      </nav>

      <div class="sb-footer">
        <button type="button" class="sb-item sb-switch" data-theme-switch role="switch" aria-checked="false" data-tip="Mode malam">
          <span class="sb-icon"><i data-theme-icon data-lucide="moon" aria-hidden="true"></i></span>
          <span class="sb-label sb-hide">Mode malam</span>
          <span class="sb-track sb-hide" aria-hidden="true"><span></span></span>
        </button>

        <div class="relative">
          <button type="button" id="account-toggle" class="sb-profile" aria-expanded="false" aria-controls="account-popover" data-tip="{{ $user->name }} · {{ $user->isAdmin() ? 'Admin' : 'Paket ' . $planBadge }}">
            <span class="sb-avatar" aria-hidden="true">
              {{ $initials }}
              <span data-health-dot class="sb-online bg-slate-400"></span>
            </span>
            <span class="sb-hide min-w-0 flex-1 text-left">
              <span class="flex min-w-0 items-center gap-1.5">
                <span class="truncate text-sm font-medium text-white">{{ $user->name }}</span>
                <span class="sb-plan" data-plan="{{ $planKey }}" id="sb-plan-badge">{{ $planBadge }}</span>
              </span>
              <span class="block truncate text-[13px] text-white/90">{{ $user->email }}</span>
            </span>
            <span class="sr-only">Menu akun</span>
          </button>

          <div id="account-popover" class="account-popover" hidden>
            <div class="px-2.5 pb-2 pt-1.5">
              <p class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ $user->name }}</p>
              <p class="truncate text-[13px] text-slate-600 dark:text-slate-400">{{ $user->email }}</p>
              <p class="mt-1.5"><span class="badge badge-neutral">{{ $roleLabel }}</span></p>
            </div>
            @unless ($user->isAdmin())
              <a href="{{ route('plans') }}" class="popover-item">Paket {{ $user->planInfo()['label'] }} · ganti paket (simulasi)</a>
            @endunless
            <div class="border-t border-slate-200 dark:border-slate-800 pt-1.5 space-y-0.5">
              <button type="button" id="health-indicator" class="popover-item" title="Klik untuk memeriksa ulang">
                <span data-health-dot class="ml-1 mr-1 size-2 shrink-0 rounded-full bg-slate-400" aria-hidden="true"></span>
                <span id="health-text" class="min-w-0 flex-1 py-1.5 text-left leading-snug">Memeriksa layanan…</span>
              </button>
              <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="popover-item">
                  <i data-lucide="log-out" aria-hidden="true"></i> Keluar
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </aside>
  </div>
  <div id="sidebar-backdrop" class="sb-backdrop" hidden></div>

  <div class="app-main min-w-0 flex-1">
    <main class="mx-auto max-w-7xl px-4 py-6 lg:px-10 lg:py-10">
      @if (session('status'))
        <div role="status" class="mb-6 rounded-lg border border-ok-line bg-ok-soft px-4 py-3 text-sm text-ok">{{ session('status') }}</div>
      @endif
      @if (session('error'))
        <div role="alert" class="mb-6 rounded-lg border border-danger-line bg-danger-soft px-4 py-3 text-sm text-danger-text">{{ session('error') }}</div>
      @endif

      @can('logs.view') @include('dashboard.overview') @endcan
      @can('scan.run') @include('dashboard.inspect') @endcan
      @can('logs.view') @include('dashboard.logs') @endcan
      @can('api.manage') @include('dashboard.docs') @endcan
      @can('model.view') @include('dashboard.model') @endcan
      @can('datasets.view') @include('dashboard.datasets') @endcan
      @can('landing.manage') @include('dashboard.landing') @endcan
      @can('sitescan.run') @include('dashboard.sitescan') @endcan
      @can('users.view') @include('dashboard.users') @endcan
    </main>
  </div>
</div>

<div id="alert-stack" class="alert-stack" aria-live="assertive"></div>

<dialog id="block-dialog" class="card m-auto w-[min(30rem,92vw)] p-0 text-slate-900 dark:text-slate-100 backdrop:bg-black/50" aria-labelledby="block-title">
  <form id="block-form" class="card-body space-y-4">
    <h3 id="block-title" class="card-title">Tindak <span id="block-ip" class="font-mono"></span></h3>
    <input type="hidden" name="ip_address">
    <p id="block-private" class="badge badge-warn whitespace-normal" hidden>Ini alamat jaringan privat. Bila semua pengunjung muncul dengan IP ini, server ada di balik NAT dan memblokir seluruh IP akan memblokir semua orang.</p>
    <fieldset class="space-y-1.5">
      <legend class="field-label">Tindakan</legend>
      <label class="flex gap-2"><input type="radio" name="action" value="warn" checked> Peringatkan (tampil sekali, masih bisa lanjut)</label>
      <label class="flex gap-2"><input type="radio" name="action" value="temp:30"> Blokir 30 menit</label>
      <label class="flex gap-2"><input type="radio" name="action" value="temp:60"> Blokir 1 jam</label>
      <label class="flex gap-2"><input type="radio" name="action" value="temp:1440"> Blokir 24 jam</label>
      <label class="flex gap-2"><input type="radio" name="action" value="permanent"> Blokir tetap (sampai dibuka)</label>
      <label class="flex gap-2"><input type="radio" name="action" value="allow"> Jangan diblokir (daftar aman; serangannya tetap ditolak)</label>
    </fieldset>
    <fieldset class="space-y-1.5">
      <legend class="field-label">Sasaran</legend>
      <label class="flex gap-2"><input type="radio" name="scope" value="device" checked> Perangkat ini saja (<span id="block-device" class="font-mono"></span>)</label>
      <label class="flex gap-2"><input type="radio" name="scope" value="ip"> Seluruh IP (semua pengguna jaringan itu)</label>
      <label class="flex gap-2"><input type="checkbox" name="all_sites" value="1"> Terapkan di semua website saya</label>
    </fieldset>
    <div class="flex justify-end gap-2">
      <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Batal</button>
      <button type="submit" class="btn btn-primary">Terapkan</button>
    </div>
  </form>
</dialog>

<div id="sb-tip" class="sb-tip" role="tooltip" hidden></div>
<div id="toast" role="status" aria-live="polite"
  class="fixed bottom-4 left-1/2 z-50 -translate-x-1/2 rounded-lg bg-slate-900 dark:bg-slate-100 px-4 py-2.5 text-sm text-white dark:text-slate-900 shadow-lg" hidden></div>
@endsection
