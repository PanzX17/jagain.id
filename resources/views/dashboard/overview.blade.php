<section data-view="overview" data-title="Ringkasan" hidden>
  <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h2 class="text-xl">Ringkasan trafik</h2>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Semua angka dihitung langsung dari tabel <code class="text-slate-900 dark:text-slate-100">scan_histories</code>.</p>
    </div>
    <span id="stats-updated" class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite"></span>
  </div>

  <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="card card-lift p-5">
      <p class="stat-label">Permintaan diperiksa</p>
      <p class="stat-value" data-stat="total">–</p>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-400"><span data-stat="total24">–</span> dalam 24 jam terakhir</p>
    </div>
    <div class="card card-lift p-5">
      <p class="stat-label">Diblokir</p>
      <p class="stat-value text-danger" data-stat="blocked">–</p>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-400"><span data-stat="blocked24">–</span> dalam 24 jam terakhir</p>
    </div>
    <div class="card card-lift p-5">
      <p class="stat-label">Diizinkan</p>
      <p class="stat-value text-ok" data-stat="allowed">–</p>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Lolos pemeriksaan</p>
    </div>
    <div class="card card-lift p-5">
      <p class="stat-label">Rasio blokir</p>
      <p class="stat-value" data-stat="ratio">–</p>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Dari seluruh permintaan</p>
    </div>
  </div>

  @can('api.manage')
    <div id="health-section" class="mt-6" hidden>
      <h3 class="card-title mb-1">Kondisi website</h3>
      <p class="mb-3 text-sm text-slate-600 dark:text-slate-400">Garis hijau: waktu respons (dicek tiap menit). Garis merah: serangan.</p>
      <div id="health-grid" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"></div>
    </div>
  @endcan

  <div class="mt-6 grid gap-6 xl:grid-cols-3">
    <div class="card card-lift xl:col-span-2">
      <div class="card-header">
        <h3 class="card-title">Aktivitas 7 hari terakhir</h3>
      </div>
      <div class="card-body">
        <div class="relative h-64">
          <canvas id="chart-daily" role="img" aria-label="Grafik jumlah permintaan diblokir dan diizinkan per hari, 7 hari terakhir"></canvas>
        </div>
      </div>
    </div>

    <div class="card card-lift">
      <div class="card-header">
        <h3 class="card-title">Jenis serangan diblokir</h3>
      </div>
      <div class="card-body">
        <ul id="type-breakdown" class="space-y-4"></ul>
        <p id="type-breakdown-empty" class="text-sm text-slate-600 dark:text-slate-400" hidden>Belum ada serangan yang diblokir.</p>
      </div>
    </div>
  </div>

  <div class="card mt-6">
    <div class="card-header">
      <h3 class="card-title">Kejadian terbaru</h3>
      <a href="#logs" class="text-sm font-medium text-blue-700 dark:text-blue-400 hover:underline">Lihat semua log</a>
    </div>
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Sumber IP</th>
            <th scope="col">Endpoint</th>
            <th scope="col">Payload</th>
            <th scope="col">Klasifikasi</th>
            <th scope="col">Tindakan</th>
          </tr>
        </thead>
        <tbody id="recent-body">
          <tr><td colspan="6" class="text-slate-600 dark:text-slate-400">Memuat…</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</section>
