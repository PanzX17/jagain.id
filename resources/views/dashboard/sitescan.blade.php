<style>
  .ss-sev { display: inline-flex; align-items: center; gap: .35rem; border-radius: 9999px; border: 1px solid transparent; padding: .1rem .6rem; font-size: .8125rem; font-weight: 600; white-space: nowrap; }
  .ss-sev::before { content: ''; width: .5rem; height: .5rem; border-radius: 9999px; background: currentColor; }
  .ss-sev[data-sev="critical"] { color: #991b1b; background: #fee2e2; border-color: #fecaca; }
  .ss-sev[data-sev="high"] { color: #9a2f17; background: #fde4de; border-color: #f7c1b4; }
  .ss-sev[data-sev="medium"] { color: #854d0e; background: #fef3c7; border-color: #fde68a; }
  .ss-sev[data-sev="low"] { color: #0b2f2a; background: #a8f0dc; border-color: #7fdcc3; }
  .ss-sev[data-sev="info"] { color: #3f4a46; background: #e5e9e7; border-color: #cfd6d3; }
  .dark .ss-sev[data-sev="critical"] { color: #fecaca; background: rgb(153 27 27 / .45); border-color: #b91c1c; }
  .dark .ss-sev[data-sev="high"] { color: #ffd0c4; background: rgb(232 85 58 / .28); border-color: #e8553a; }
  .dark .ss-sev[data-sev="medium"] { color: #fde68a; background: rgb(180 83 9 / .35); border-color: #b45309; }
  .dark .ss-sev[data-sev="low"] { color: #a8f0dc; background: rgb(168 240 220 / .14); border-color: rgb(168 240 220 / .4); }
  .dark .ss-sev[data-sev="info"] { color: #cfd6d3; background: rgb(255 255 255 / .08); border-color: rgb(255 255 255 / .18); }
  .ss-bar { height: .5rem; border-radius: 9999px; background: rgb(0 0 0 / .08); overflow: hidden; }
  .dark .ss-bar { background: rgb(255 255 255 / .12); }
  .ss-bar > i { display: block; height: 100%; width: 0; background: #14594d; transition: width .4s ease; }
  .dark .ss-bar > i { background: #a8f0dc; }
  @media (prefers-reduced-motion: reduce) { .ss-bar > i { transition: none; } }
  .ss-finding > summary { cursor: pointer; list-style: none; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; padding: .75rem 1rem; }
  .ss-finding > summary::-webkit-details-marker { display: none; }
</style>

<section data-view="sitescan" data-title="Uji Keamanan Website" hidden>
  <div class="mb-6">
    <h2 class="text-xl">Uji Keamanan Website</h2>
    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Pindai celah umum pada domain milik Anda sendiri dan dapatkan penjelasan serta saran perbaikan.</p>
  </div>

  <div role="note" class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/80 dark:text-amber-100">
    <strong>Gunakan hanya pada website yang Anda miliki atau punya izin tertulis untuk menguji.</strong>
    Memindai sistem tanpa izin dapat melanggar hukum (mis. UU ITE). Fitur ini hanya <em>mendeteksi dan melaporkan</em>; tidak ada eksploitasi, brute-force, atau uji beban. Setiap pemindaian dicatat di audit log (siapa, domain, waktu, cakupan). Target ke IP privat/loopback ditolak.
  </div>

  <form id="ss-form" class="card card-body mb-6 grid gap-5" novalidate>
    <div>
      <label for="ss-domain" class="field-label">Domain atau URL</label>
      <input id="ss-domain" name="domain" type="text" class="input" placeholder="contoh.co.id atau https://contoh.co.id" autocomplete="off" inputmode="url" spellcheck="false" required aria-describedby="ss-domain-help ss-error">
      <p id="ss-domain-help" class="mt-1 text-sm text-slate-600 dark:text-slate-400">Hanya http/https; port bebas (mis. contoh.co.id:8443).</p>
    </div>

    <fieldset>
      <legend class="field-label">Cakupan pemindaian</legend>
      @foreach (\App\Models\SiteScan::GROUPS as $group => $keys)
        <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">{{ $group }}</p>
        <div class="mt-1 grid gap-2 sm:grid-cols-2">
          @foreach ($keys as $key)
            <label class="flex items-start gap-2 text-sm">
              <input type="checkbox" name="scopes" value="{{ $key }}" @checked(in_array($key, ['headers', 'tls', 'nuclei', 'cookies', 'cors', 'clickjacking', 'error_verbose', 'csrf', 'dns_email', 'http_methods', 'page_content'], true)) class="mt-0.5 size-4 rounded border-slate-300 dark:border-slate-600 accent-blue-700 dark:accent-blue-500">
              <span>{{ \App\Models\SiteScan::SCOPES[$key] }}@if ($key === 'ports') <span class="text-slate-600 dark:text-slate-400">(opsional, nmap -sV --top-ports 100 -T3)</span>@endif @if ($key === 'login_enum') <span class="text-slate-600 dark:text-slate-400">(maks 2 percobaan login, jeda 3 detik)</span>@endif</span>
            </label>
          @endforeach
        </div>
      @endforeach
    </fieldset>

    <div>
      <label for="ss-depth" class="field-label">Kedalaman</label>
      <select id="ss-depth" name="depth" class="input max-w-xs">
        <option value="standar">Standar</option>
        <option value="menyeluruh">Menyeluruh (mengizinkan enumerasi username login)</option>
      </select>
    </div>

    <label class="flex items-start gap-2 text-sm">
      <input id="ss-consent" type="checkbox" name="consent" class="mt-0.5 size-4 rounded border-slate-300 dark:border-slate-600 accent-blue-700 dark:accent-blue-500">
      <span>Saya menyatakan memiliki wewenang atas domain ini (pemilik atau punya izin tertulis dari pemilik) dan bertanggung jawab atas pemindaian ini.</span>
    </label>

    <div role="alert" id="ss-error" class="rounded-lg border border-danger-line bg-danger-soft px-4 py-3 text-sm text-danger-text" hidden></div>

    <div>
      <button type="submit" id="ss-submit" class="btn btn-primary" disabled>
        <i data-lucide="shield-check" aria-hidden="true"></i> Mulai pemindaian
      </button>
    </div>
  </form>

  <p id="ss-live" class="sr-only" role="status" aria-live="polite"></p>

  <div class="grid gap-6 xl:grid-cols-[22rem_1fr]">
    <div class="card">
      <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
        <div>
          <h3 class="text-base">Riwayat pemindaian</h3>
          <p class="text-sm text-slate-600 dark:text-slate-400">Tersimpan di akun Anda. Memindai domain yang sama lagi memperbarui barisnya.</p>
        </div>
        <button type="button" id="ss-refresh" class="btn btn-secondary btn-sm" aria-label="Muat ulang daftar"><i data-lucide="refresh-cw" aria-hidden="true"></i></button>
      </div>
      <ul id="ss-list" class="divide-y divide-slate-200 dark:divide-slate-700" aria-label="Daftar pemindaian"></ul>
      <p id="ss-empty" class="px-4 py-6 text-sm text-slate-600 dark:text-slate-400">Belum ada pemindaian.</p>
    </div>

    <div class="card card-body" id="ss-detail" aria-live="off">
      <p class="text-sm text-slate-600 dark:text-slate-400">Pilih pemindaian di daftar untuk melihat hasilnya.</p>
    </div>
  </div>
</section>
