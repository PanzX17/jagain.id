@php
  $base = rtrim(config('app.url'), '/');
  $host = parse_url($base, PHP_URL_HOST) ?? '';
  $isLocalUrl = in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.test');
  $snip = fn (string $name) => str_replace('__JAGAIN_URL__', $base, (string) file_get_contents(resource_path("snippets/{$name}.txt")));
  $canManageClients = Gate::allows('api.manage');
  $muted = 'text-slate-600 dark:text-slate-400';
  $body = 'text-slate-700 dark:text-slate-300';
  $code = 'text-slate-900 dark:text-slate-100';
  $link = 'font-medium text-blue-700 dark:text-blue-400 hover:underline';
  $stepNum = 'flex size-8 shrink-0 items-center justify-center rounded-full bg-blue-700 dark:bg-blue-600 text-sm font-semibold text-white';
@endphp
{{-- "Hubungkan website": three views, one per sidebar sub-item. --}}

{{-- ═══ Kelola website & API key ═══ --}}
<section data-view="sites-keys" data-title="Kelola website & API key" hidden data-can-manage-clients="{{ $canManageClients ? '1' : '0' }}">
  <div class="mb-6">
    <h2 class="text-xl">Kelola website & API key</h2>
    <p class="mt-1 max-w-3xl text-sm {{ $muted }}">
      Pasang middleware kecil di website Anda. Setiap request pengunjung yang membawa input diperiksa jagain.id
      lebih dulu, lalu ditolak (HTTP 403) bila terdeteksi serangan. Semua kejadian langsung muncul di Ringkasan dan Log forensik.
    </p>
  </div>

  <div class="card">
    <div class="card-header">
      <h3 class="card-title">Daftarkan website & buat API key</h3>
    </div>
    <div class="card-body space-y-4 text-sm">
      <p class="{{ $body }}">
        Setiap website mendapat API key sendiri. Kunci bisa dinonaktifkan kapan saja tanpa mengganggu website lain,
        dan log menunjukkan dari website mana setiap serangan datang.
      </p>

      @if ($canManageClients)
        <p id="client-quota" class="flex flex-wrap items-center gap-2 rounded-md border border-slate-200 dark:border-slate-800 px-3.5 py-2.5 {{ $body }}" aria-live="polite" hidden></p>
        <form id="client-form" class="grid gap-4 md:grid-cols-[1fr_1fr_auto] md:items-end" novalidate>
          <div>
            <label for="client-name" class="field-label">Nama website</label>
            <input id="client-name" name="name" type="text" class="input" placeholder="Toko Online Kampus" required>
          </div>
          <div>
            <label for="client-domain" class="field-label">Domain <span class="font-normal {{ $muted }}">(opsional)</span></label>
            <input id="client-domain" name="domain" type="text" class="input" placeholder="toko.domain-anda.com">
          </div>
          <button type="submit" class="btn btn-primary"><i data-lucide="key-round" aria-hidden="true"></i> Buat API key</button>
        </form>
        <p id="client-error" class="field-error" hidden></p>

        <div id="client-new-key" class="rounded-md border border-ok-line bg-ok-soft p-4" hidden>
          <p class="font-medium text-ok">API key untuk <span id="client-new-name"></span></p>
          <p class="mt-1 text-ok">Salin sekarang. Kunci ini tidak akan ditampilkan lagi.</p>
          <div class="mt-3 flex flex-wrap items-center gap-2">
            <code id="client-new-value" class="break-all rounded bg-white dark:bg-slate-950 px-2.5 py-1.5 font-mono text-[13px] text-slate-900 dark:text-slate-100"></code>
            <button type="button" class="btn btn-secondary btn-sm" data-copy="#client-new-value">Salin</button>
          </div>
        </div>

        <div class="overflow-x-auto rounded-md border border-slate-200 dark:border-slate-800">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">Website</th>
                <th scope="col">Kunci</th>
                <th scope="col">Status</th>
                <th scope="col">Terakhir terhubung</th>
                <th scope="col" class="text-right">Request</th>
                <th scope="col"><span class="sr-only">Aksi</span></th>
              </tr>
            </thead>
            <tbody id="clients-body">
              <tr><td colspan="6" class="{{ $muted }}">Memuat…</td></tr>
            </tbody>
          </table>
        </div>
      @else
        <p class="rounded-md border border-slate-200 dark:border-slate-800 px-3.5 py-3 {{ $body }}">
          Akun Anda tidak memiliki izin mengelola API key. Hubungi administrator.
        </p>
      @endif

      @if (!$apiKeyConfigured && Gate::allows('users.manage'))
        <p class="{{ $muted }}">
          Alternatif untuk satu website saja: isi <code class="{{ $code }}">WAF_API_KEY</code> di <code class="{{ $code }}">.env</code> server ini dan pakai nilai itu sebagai kunci.
        </p>
      @endif

      <p class="{{ $body }}">Sudah punya kunci? Lanjut ke <a href="#sites-guide" class="{{ $link }}">Panduan & middleware</a>.</p>
    </div>
  </div>

  {{-- How it works --}}
  <div class="card card-body mt-6">
    <h3 class="font-semibold">Cara kerja</h3>
    <ol class="mt-4 grid gap-3 text-sm md:grid-cols-5">
      @foreach ([
        ['Pengunjung', 'Mengirim request ke website Anda, misalnya form login atau pencarian.'],
        ['Middleware', 'Sebelum diproses aplikasi, salinan URL, query, dan body dikirim ke jagain.id.'],
        ['jagain.id', 'Model Random Forest memeriksa input dan mencatatnya di log (± 30–60 ms).'],
        ['Keputusan', 'Respons berisi action: BLOCKED atau ALLOWED.'],
        ['Website', 'BLOCKED → kirim 403. ALLOWED → lanjut ke aplikasi seperti biasa.'],
      ] as $i => [$t, $d])
        <li class="rounded-md border border-slate-200 dark:border-slate-800 p-3">
          <p class="font-medium text-slate-900 dark:text-slate-100">{{ $i + 1 }}. {{ $t }}</p>
          <p class="mt-1 {{ $body }}">{{ $d }}</p>
        </li>
      @endforeach
    </ol>
  </div>
</section>

{{-- ═══ Panduan & middleware ═══ --}}
<section data-view="sites-guide" data-title="Panduan & middleware" hidden>
  <div class="mb-6">
    <h2 class="text-xl">Panduan & middleware</h2>
    <p class="mt-1 max-w-3xl text-sm {{ $muted }}">
      Tiga langkah agar website Anda memeriksa setiap request lewat jagain.id. API key dibuat di
      <a href="#sites-keys" class="{{ $link }}">Kelola website & API key</a>.
    </p>
  </div>

  <div class="space-y-6">
    {{-- Step 1: buat API key --}}
    <div class="card">
      <div class="card-header justify-start">
        <span class="{{ $stepNum }}">1</span>
        <h3 class="card-title">Buat API key untuk website Anda</h3>
      </div>
      <div class="card-body space-y-3 text-sm">
        <p class="{{ $body }}">API key adalah "kartu masuk" website Anda ke jagain.id. Setiap website punya kunci sendiri, sehingga serangan di log jelas berasal dari website yang mana.</p>
        <ol class="list-decimal space-y-2 pl-5 {{ $body }}">
          <li>Buka <a href="#sites-keys" class="{{ $link }}">Kelola website & API key</a> (menu Hubungkan website di sidebar).</li>
          <li>Isi <strong class="font-medium">Nama website</strong> (bebas, misalnya <em>Toko Kampus</em>) dan <strong class="font-medium">Domain</strong> (opsional, misalnya <code class="{{ $code }}">toko.contoh.com</code>).</li>
          <li>Klik <strong class="font-medium">Buat API key</strong>. Kunci berawalan <code class="{{ $code }}">swaf_</code> muncul di kotak hijau. <strong class="font-medium">Salin saat itu juga</strong>: kunci hanya ditampilkan sekali dan yang tersimpan di server hanya hash-nya. Bila hilang, hapus website itu dan buat kunci baru.</li>
          <li>Perhatikan kuota di atas formulir. Jumlah website mengikuti paket langganan Anda (Free {{ config('waf.plans.free.sites') }}, Pro {{ config('waf.plans.pro.sites') }}, Business {{ config('waf.plans.business.sites') }}) dan berlaku langsung begitu paket diganti.</li>
          <li>Tes kunci dari komputer mana pun: <code class="{{ $code }}">curl {{ $base }}/api/v1/ping -H "X-API-Key: swaf_kunci_anda"</code>. Balasan <code class="{{ $code }}">"status": "ok"</code> berarti kunci benar dan akun aktif.</li>
        </ol>
        <p class="{{ $muted }}">Kunci bisa dinonaktifkan kapan saja di halaman yang sama. Request yang membawa kunci nonaktif langsung ditolak (HTTP 401).</p>
      </div>
    </div>

    {{-- Step 2 (hanya admin yang punya isi) --}}
    @can('users.manage')
    <div class="card">
      <div class="card-header justify-start">
        <span class="{{ $stepNum }}">2</span>
        <h3 class="card-title">Online-kan jagain.id</h3>
      </div>
      <div class="card-body space-y-4 text-sm">
        <p class="{{ $body }}">
          Website yang sudah online hanya bisa memanggil jagain.id lewat alamat publik HTTPS.
          URL server ini sekarang: <code class="{{ $code }}">{{ $base }}</code>
        </p>
        @can('users.manage')
        @if ($isLocalUrl)
          <p class="flex gap-2.5 rounded-md border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/70 px-3.5 py-3 text-amber-900 dark:text-amber-200">
            <i data-lucide="circle-alert" class="size-4 mt-0.5 shrink-0" aria-hidden="true"></i>
            <span>Alamat ini hanya bisa diakses dari komputer ini. Pilih salah satu cara di bawah, lalu isi <code>APP_URL</code> di <code>.env</code> dengan alamat publiknya.</span>
          </p>
        @endif

        <div data-tabs>
          <div class="segmented" role="tablist" aria-label="Cara online">
            <button type="button" role="tab" aria-selected="true" data-tab="tunnel">Uji coba (tunnel)</button>
            <button type="button" role="tab" aria-selected="false" data-tab="vps">Produksi (VPS)</button>
          </div>

          <div data-tab-panel="tunnel" class="mt-4 space-y-3">
            <p class="{{ $body }}">
              Untuk demo atau presentasi tanpa sewa server. Laptop harus tetap menyala dan URL berganti setiap tunnel dijalankan ulang.
            </p>
            <ol class="list-decimal space-y-2 pl-5 {{ $body }}">
              <li>Unduh <code class="{{ $code }}">cloudflared</code> dari situs resmi Cloudflare (gratis, tanpa akun untuk mode cepat).</li>
              <li>Pastikan Laravel (<code class="{{ $code }}">php artisan serve --port 8000</code>) dan FastAPI sudah berjalan.</li>
              <li>Jalankan perintah berikut, lalu salin URL <code class="{{ $code }}">https://….trycloudflare.com</code> yang muncul.</li>
            </ol>
            <pre class="code-block">cloudflared tunnel --url http://localhost:8000</pre>
            <ol start="4" class="list-decimal space-y-2 pl-5 {{ $body }}">
              <li>Isi <code class="{{ $code }}">APP_URL=https://….trycloudflare.com</code> di <code class="{{ $code }}">.env</code>, lalu jalankan <code class="{{ $code }}">php artisan config:clear</code>.</li>
              <li>Muat ulang halaman ini. Contoh kode di bawah otomatis memakai URL baru.</li>
            </ol>
          </div>

          <div data-tab-panel="vps" class="mt-4 space-y-3" hidden>
            <p class="{{ $body }}">
              Untuk pemakaian sungguhan: VPS Ubuntu (minimal 2 GB RAM) dengan domain atau subdomain, misalnya <code class="{{ $code }}">waf.domain-anda.com</code>.
              FastAPI hanya bisa diakses dari server itu sendiri; yang terbuka ke internet hanya Laravel lewat HTTPS.
            </p>
            <div data-tabs>
              <div class="segmented" role="tablist" aria-label="Berkas deploy">
                <button type="button" role="tab" aria-selected="true" data-tab="cmd">Perintah</button>
                <button type="button" role="tab" aria-selected="false" data-tab="systemd">systemd</button>
                <button type="button" role="tab" aria-selected="false" data-tab="nginx">Nginx</button>
              </div>
              @foreach (['cmd' => 'deploy-vps', 'systemd' => 'systemd', 'nginx' => 'nginx'] as $tab => $file)
                <div data-tab-panel="{{ $tab }}" class="relative mt-3" @if (!$loop->first) hidden @endif>
                  <button type="button" class="btn btn-secondary btn-sm absolute right-2 top-2" data-copy="#snip-{{ $file }}">Salin</button>
                  <pre id="snip-{{ $file }}" class="code-block max-h-96">{{ $snip($file) }}</pre>
                </div>
              @endforeach
            </div>
            <p class="{{ $muted }}">Salinan <code class="{{ $code }}">jagain-id.service</code> dan <code class="{{ $code }}">nginx.conf</code> juga ada di folder <code class="{{ $code }}">deploy/</code> proyek.</p>
          </div>
        </div>
        @endcan
      </div>
    </div>
    @endcan

    {{-- Step 3 --}}
    <div class="card">
      <div class="card-header justify-start">
        <span class="{{ $stepNum }}">{{ Gate::allows('users.manage') ? 3 : 2 }}</span>
        <h3 class="card-title">Simpan URL & kunci di website Anda</h3>
      </div>
      <div class="card-body space-y-3 text-sm">
        <p class="{{ $body }}">Tambahkan ke file <code class="{{ $code }}">.env</code> (atau pengaturan environment hosting) <strong class="font-medium">di website yang ingin dilindungi</strong>, bukan di server jagain.id.</p>
        <div class="relative">
          <button type="button" class="btn btn-secondary btn-sm absolute right-2 top-2" data-copy="#snip-env">Salin</button>
          <pre id="snip-env" class="code-block">JAGAIN_URL={{ $base }}
JAGAIN_API_KEY=swaf_kunci_dari_halaman_kelola_website</pre>
        </div>
        <p class="{{ $muted }}">Jangan menaruh API key di kode JavaScript yang berjalan di browser. Pemanggilan harus dari server website.</p>
      </div>
    </div>

    {{-- Step 4 --}}
    <div class="card">
      <div class="card-header justify-start">
        <span class="{{ $stepNum }}">{{ Gate::allows('users.manage') ? 4 : 3 }}</span>
        <h3 class="card-title">Pasang middleware</h3>
      </div>
      <div class="card-body space-y-3 text-sm" data-tabs>
        <p class="{{ $body }}">
          Pilih sesuai teknologi website Anda. Semua contoh melewati request tanpa input, tidak mengirim kata sandi,
          memakai batas waktu 2 detik, dan tetap meneruskan request bila jagain.id tidak terjangkau.
        </p>
        <div class="segmented flex-wrap" role="tablist" aria-label="Teknologi website">
          <button type="button" role="tab" aria-selected="true" data-tab="ai">Pakai AI (prompt)</button>
          <button type="button" role="tab" aria-selected="false" data-tab="laravel">Laravel</button>
          <button type="button" role="tab" aria-selected="false" data-tab="php">PHP / WordPress</button>
          <button type="button" role="tab" aria-selected="false" data-tab="express">Node.js Express</button>
          <button type="button" role="tab" aria-selected="false" data-tab="flask">Python Flask</button>
        </div>
        <div data-tab-panel="ai" class="space-y-3">
          <p class="{{ $body }}">
            Tidak ingin menulis kode sendiri? Tempel prompt ini ke asisten AI yang membaca proyek Anda (Claude Code, Cursor, Copilot, ChatGPT, dll.).
            Prompt sudah berisi alamat jagain.id dan aturan API. <strong class="font-medium">Ganti</strong> bagian kunci dengan
            <code class="{{ $code }}">swaf_…</code> milik Anda saat AI menanyakannya, jangan menaruh kunci di dalam prompt bila AI-nya layanan publik.
          </p>
          <div class="relative">
            <button type="button" class="btn btn-secondary btn-sm absolute right-2 top-2" data-copy="#snip-prompt-ai">Salin prompt</button>
            <pre id="snip-prompt-ai" class="code-block max-h-[32rem] whitespace-pre-wrap">{{ $snip('prompt-ai') }}</pre>
          </div>
          <p class="{{ $muted }}">Setelah AI selesai, isi <code class="{{ $code }}">JAGAIN_URL</code> dan <code class="{{ $code }}">JAGAIN_API_KEY</code> di environment website, jalankan ulang aplikasinya, lalu uji di bawah.</p>
        </div>
        @foreach (['laravel', 'php', 'express', 'flask'] as $name)
          <div data-tab-panel="{{ $name }}" class="relative" hidden>
            <button type="button" class="btn btn-secondary btn-sm absolute right-2 top-2" data-copy="#snip-{{ $name }}">Salin</button>
            <pre id="snip-{{ $name }}" class="code-block max-h-[32rem]">{{ $snip($name) }}</pre>
          </div>
        @endforeach
        <p class="{{ $body }}">Setelah terpasang, uji di <a href="#sites-reference" class="{{ $link }}">Uji & referensi API</a>.</p>
      </div>
    </div>
  </div>
</section>

{{-- ═══ Uji & referensi API ═══ --}}
<section data-view="sites-reference" data-title="Uji & referensi API" hidden>
  <div class="mb-6">
    <h2 class="text-xl">Uji & referensi API</h2>
    <p class="mt-1 max-w-3xl text-sm {{ $muted }}">
      Pastikan website Anda sudah terhubung, lalu gunakan referensi di bawah bila ingin memanggil API secara langsung.
    </p>
  </div>

  <div class="space-y-6">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Uji koneksi & serangan percobaan</h3></div>
      <div class="card-body space-y-3 text-sm">
        <p class="{{ $body }}"><strong class="font-medium">a. Cek kunci & URL.</strong> Jalankan dari server website Anda. Respons <code class="{{ $code }}">"status": "ok"</code> berarti terhubung.</p>
        <div class="relative">
          <button type="button" class="btn btn-secondary btn-sm absolute right-2 top-2" data-copy="#snip-ping">Salin</button>
          <pre id="snip-ping" class="code-block">curl {{ $base }}/api/v1/ping -H "X-API-Key: swaf_kunci_anda" -H "Accept: application/json"</pre>
        </div>
        <p class="{{ $body }}"><strong class="font-medium">b. Kirim serangan percobaan ke website Anda</strong> (bukan ke jagain.id). Hasilnya harus HTTP 403.</p>
        <div class="relative">
          <button type="button" class="btn btn-secondary btn-sm absolute right-2 top-2" data-copy="#snip-attack">Salin</button>
          <pre id="snip-attack" class="code-block">curl -i "https://website-anda.com/?q=1%27%20OR%20%271%27%3D%271"</pre>
        </div>
        <p class="{{ $body }}">
          <strong class="font-medium">c. Lihat hasilnya</strong> di <a href="#logs" class="{{ $link }}">Log forensik</a>:
          kolom Sumber menampilkan nama website. Kolom "Terakhir terhubung" di <a href="#sites-keys" class="{{ $link }}">Kelola website & API key</a> juga ikut diperbarui.
        </p>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h3 class="card-title">Pantau secara realtime</h3></div>
 <div class="card-body text-sm">
        <ul class="list-disc space-y-1.5 pl-5 {{ $body }}">
          <li><strong class="font-medium">Alur realtime:</strong> setiap request pengunjung yang diperiksa langsung tercatat saat itu juga; tidak ada jeda batch. Buka Ringkasan atau Log forensik dan serangan percobaan muncul dalam hitungan detik.</li>
          <li><a href="#overview" class="{{ $link }}">Ringkasan</a> memperbarui angka dan kejadian terbaru setiap 5 detik selama halaman terbuka.</li>
          <li>Log forensik memuat ulang halaman pertamanya setiap 5 detik, bisa difilter per jenis serangan, dan diekspor ke CSV untuk laporan insiden.</li>
          <li>Kode insiden di halaman 403 (misalnya <code class="{{ $code }}">#128</code>) sama dengan ID di Log forensik, sehingga keluhan pengguna bisa dilacak.</li>
        </ul>
      </div>
    </div>

    {{-- Reference --}}
    <div class="card">
      <div class="card-header"><h3 class="card-title">Referensi endpoint</h3></div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead><tr><th scope="col">Endpoint</th><th scope="col">Kegunaan</th><th scope="col">Body JSON</th></tr></thead>
          <tbody>
            <tr>
              <td class="whitespace-nowrap font-mono text-[13px]">GET /api/v1/ping</td>
              <td>Tes kunci & koneksi, tidak mencatat log</td>
              <td class="{{ $muted }}">–</td>
            </tr>
            <tr>
              <td class="whitespace-nowrap font-mono text-[13px]">POST /api/v1/inspect-traffic</td>
              <td>Periksa satu request HTTP lengkap (dipakai middleware)</td>
              <td class="font-mono text-[13px]">url, method, query_params, body, ip_address, track, device_id, user_agent, owner_token</td>
            </tr>
            <tr>
              <td class="whitespace-nowrap font-mono text-[13px]">POST /api/v1/scan</td>
              <td>Periksa satu string, misalnya satu kolom form</td>
              <td class="font-mono text-[13px]">payload, endpoint, ip_address</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="card-body grid gap-6 text-sm xl:grid-cols-2">
        <div>
          <p class="font-medium">Contoh respons</p>
          <pre class="code-block mt-2">{
  "status": "success",
  "action": "BLOCKED",
  "prediction": 1,
  "attack_type": "SQL Injection",
  "risk_level": "CRITICAL",
  "confidence_score": 98.0,
  "engine": "model",
  "inspection_time_ms": 41.3,
  "mitigation_advice": "Gunakan prepared statement ...",
  "log_id": 128,
  "created_at": "2026-11-19T12:30:00+00:00"
}</pre>
          <p class="mt-2 {{ $muted }}"><code class="{{ $code }}">engine</code> bernilai <code class="{{ $code }}">heuristic</code> bila model AI sedang offline dan server memakai aturan regex cadangan.</p>
        </div>
        <div>
          <p class="font-medium">Kode status</p>
          <dl class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ([
              '200' => 'Berhasil. Baca field action.',
              '401' => 'Header X-API-Key tidak ada, salah, atau website dinonaktifkan.',
              '422' => 'Body tidak valid, misalnya URL, query, dan body semuanya kosong.',
              '429' => 'Batas request per menit terlampaui.',
              '503' => 'Server belum punya API key sama sekali (mode produksi).',
            ] as $k => $v)
              <div class="grid grid-cols-[4rem_1fr] gap-3 py-2">
                <dt class="font-mono text-[13px] {{ $code }}">{{ $k }}</dt>
                <dd class="{{ $body }}">{{ $v }}</dd>
              </div>
            @endforeach
          </dl>
        </div>
      </div>
    </div>

    {{-- Production notes --}}
    <div class="card card-body text-sm">
      <h3 class="font-semibold">Sebelum dipakai di website sungguhan</h3>
      <ul class="mt-3 list-disc space-y-2 pl-5 {{ $body }}">
        <li><strong class="font-medium">Latensi.</strong> Setiap request dengan input bertambah waktu pemeriksaan ditambah jarak jaringan. Taruh jagain.id di region yang sama dengan website.</li>
        <li><strong class="font-medium">Fail-open.</strong> Contoh kode meneruskan request bila WAF mati, agar website tetap jalan. Untuk halaman sangat sensitif, ubah menjadi menolak (fail-closed).</li>
        <li><strong class="font-medium">Salah blokir.</strong> Pada data uji, sebagian kecil request normal ikut diblokir @can('model.view')(lihat <a href="#model" class="{{ $link }}">Evaluasi & metrik</a>)@endcan. Uji dulu di staging, dan lewati endpoint yang memang menerima kode, misalnya editor artikel.</li>
        <li><strong class="font-medium">Data pribadi.</strong> Input yang dikirim tersimpan di log. Kata sandi sudah dibuang oleh contoh kode; tambahkan field lain yang sensitif (nomor kartu, NIK) ke daftar pengecualian.</li>
        <li><strong class="font-medium">Batas request.</strong> {{ config('waf.api_rate_per_minute') }} request per menit per website (ubah lewat <code class="{{ $code }}">WAF_API_RATE</code>). Bila terlampaui, API membalas 429 dan contoh kode meneruskan request.</li>
        <li><strong class="font-medium">Bukan pengganti kode aman.</strong> WAF adalah lapisan tambahan. Prepared statement dan output encoding tetap wajib.</li>
      </ul>
    </div>
  </div>
</section>
