<section data-view="logs" data-title="Log forensik" hidden>
  <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h2 class="text-xl">Log forensik</h2>
      <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Setiap permintaan yang diperiksa, dari dashboard maupun dari API eksternal.</p>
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
            <th scope="col">Sumber</th>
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
</section>
