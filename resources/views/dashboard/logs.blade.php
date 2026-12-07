<section data-view="logs" data-title="Log forensik" hidden>
  <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h2 class="text-xl">Log forensik</h2>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Pilih satu website; log dan pengunjungnya tidak dicampur dengan website lain.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      @can('logs.export')
        <a id="logs-export" href="{{ route('app.logs.export') }}" class="btn btn-secondary">
          <i data-lucide="download" aria-hidden="true"></i> Ekspor CSV
        </a>
      @endcan
      @can('logs.clear')
        <button type="button" id="logs-clear" class="btn btn-danger">
          <i data-lucide="trash-2" aria-hidden="true"></i> Hapus semua log
        </button>
      @endcan
    </div>
  </div>

  <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div class="w-full sm:w-80">
      <label for="logs-site" class="field-label">Website</label>
      <select id="logs-site" class="input" data-local="{{ Auth::user()->isAdmin() ? '1' : '0' }}"></select>
    </div>
    <div id="logs-tabs" class="segmented" role="tablist" aria-label="Tampilan" hidden>
      <button type="button" role="tab" data-log-tab="log" aria-selected="true">Log request</button>
      <button type="button" role="tab" data-log-tab="visitors" aria-selected="false">Pengunjung &amp; blokir</button>
    </div>
  </div>

  <div id="logs-panel">
  <form id="logs-filter" class="card card-body mb-4 grid gap-4 md:grid-cols-[1fr_14rem_11rem]" role="search">
    <div>
      <label for="logs-q" class="field-label">Cari</label>
      <input id="logs-q" name="q" type="search" class="input" placeholder="ID, IP, endpoint, atau isi payload" autocomplete="off">
    </div>
    <div>
      <label for="logs-type" class="field-label">Klasifikasi</label>
      <select id="logs-type" name="type" class="input">
        <option value="">Semua</option>
        @foreach (\App\Http\Controllers\LogController::TYPES as $t)
          <option value="{{ $t }}">{{ $t }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="logs-action" class="field-label">Tindakan</label>
      <select id="logs-action" name="action" class="input">
        <option value="">Semua</option>
        <option value="BLOCKED">Diblokir</option>
        <option value="ALLOWED">Diizinkan</option>
      </select>
    </div>
  </form>

  <div class="card">
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">ID</th>
            <th scope="col">Waktu</th>
            <th scope="col">IP pengunjung</th>
            <th scope="col">Endpoint</th>
            <th scope="col" class="min-w-64">Payload</th>
            <th scope="col">Klasifikasi</th>
            <th scope="col" class="text-right">Keyakinan</th>
            <th scope="col">Tindakan</th>
          </tr>
        </thead>
        <tbody id="logs-body">
          <tr><td colspan="8" class="text-slate-600 dark:text-slate-400">Memuat…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 dark:border-slate-800 px-4 py-3">
      <p id="logs-summary" class="text-sm text-slate-600 dark:text-slate-400"></p>
      <div class="flex gap-2">
        <button type="button" id="logs-prev" class="btn btn-secondary btn-sm" disabled>
          <i data-lucide="chevron-left" aria-hidden="true"></i> Sebelumnya
        </button>
        <button type="button" id="logs-next" class="btn btn-secondary btn-sm" disabled>
          Berikutnya <i data-lucide="chevron-right" aria-hidden="true"></i>
        </button>
      </div>
    </div>
  </div>
  </div>

  <div id="visitors-panel" hidden>
    <form id="ip-form" class="card card-body mb-6 flex flex-wrap items-end gap-3">
      <div class="w-full sm:w-80">
        <label for="ip-input" class="field-label">Tindak IP tertentu</label>
        <input id="ip-input" name="ip" type="text" class="input input-mono" placeholder="203.0.113.10" autocomplete="off" spellcheck="false" required>
      </div>
      <button type="submit" class="btn btn-secondary">Blokir atau amankan</button>
    </form>

    <div class="card">
      <div class="card-header"><h3 class="card-title">Pengunjung</h3></div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">IP</th>
              <th scope="col">Perangkat</th>
              <th scope="col" class="text-right">Request</th>
              <th scope="col" class="text-right">Serangan</th>
              <th scope="col">Terakhir</th>
              <th scope="col">Status</th>
              <th scope="col"><span class="sr-only">Aksi</span></th>
            </tr>
          </thead>
          <tbody id="visitors-body"><tr><td colspan="7">Memuat…</td></tr></tbody>
        </table>
      </div>
    </div>

    <div class="card mt-6">
      <div class="card-header"><h3 class="card-title">Blokir &amp; daftar aman</h3></div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr><th scope="col">IP</th><th scope="col">Perangkat</th><th scope="col">Tindakan</th><th scope="col">Alasan</th><th scope="col"><span class="sr-only">Aksi</span></th></tr>
          </thead>
          <tbody id="blocks-body"></tbody>
        </table>
      </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
      <div class="card">
        <div class="card-header"><h3 class="card-title">Aturan blokir otomatis</h3></div>
        <form id="rules-form" class="card-body grid gap-4 sm:grid-cols-2">
          <div><label for="rule-warn" class="field-label">Peringatan setelah (serangan / 10 menit)</label><input id="rule-warn" name="warn_after" type="number" min="1" max="100" class="input" required></div>
          <div><label for="rule-block" class="field-label">Blokir setelah (serangan / 10 menit)</label><input id="rule-block" name="block_after" type="number" min="1" max="100" class="input" required></div>
          <div><label for="rule-login" class="field-label">Batas login / 5 menit</label><input id="rule-login" name="login_limit" type="number" min="3" max="1000" class="input" required></div>
          <div><label for="rule-rate" class="field-label">Batas request / menit</label><input id="rule-rate" name="rate_limit" type="number" min="10" max="10000" class="input" required></div>
          <p class="field-hint sm:col-span-2">Pelanggaran pertama diblokir 30 menit; mengulang dalam 7 hari diblokir tetap. Isi 1 bila ingin langsung memblokir pada serangan pertama.</p>
          <div class="sm:col-span-2"><button type="submit" class="btn btn-primary">Simpan aturan</button></div>
        </form>
      </div>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Link akses pemilik</h3></div>
        <div class="card-body">
          <p class="text-sm text-slate-600 dark:text-slate-400">Buka link ini sekali di perangkat Anda. Perangkat itu tetap bisa masuk walaupun seluruh IP jaringan Anda diblokir. Jangan bagikan ke orang lain.</p>
          <button type="button" id="owner-link-btn" class="btn btn-secondary mt-3">Buat link</button>
          <div id="owner-link-box" class="mt-3" hidden>
            <pre id="owner-link" class="code-block whitespace-pre-wrap break-all"></pre>
            <p class="field-hint mt-1">Hanya ditampilkan sekali.</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
