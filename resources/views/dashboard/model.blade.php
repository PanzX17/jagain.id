@php
  $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
  $pct = fn ($n) => number_format((float) $n, 2, ',', '.') . '%';
@endphp
<section data-view="model" data-title="Evaluasi & metrik" hidden>
  <div class="mb-6">
    <h2 class="text-xl">Evaluasi model</h2>
    <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-400">
      Performa TF-IDF + Random Forest pada data uji yang tidak dipakai saat pelatihan.
      @if ($metrics)
        Dihitung oleh <code class="text-slate-900 dark:text-slate-100">backend/evaluate.py</code> pada
        {{ \Carbon\Carbon::parse($metrics['generated_at'])->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB.
      @endif
    </p>
  </div>

  @if (!$metrics)
    <div class="card card-body text-sm">
      <p class="font-medium">File <code>models/metrics.json</code> belum ada.</p>
      <p class="mt-1 text-slate-600 dark:text-slate-400">Jalankan <code class="text-slate-900 dark:text-slate-100">python backend/evaluate.py</code> dari root proyek untuk menghitung metrik dari model yang sedang dipakai.</p>
    </div>
  @else
    @php
      $s = $metrics['scores'];
      $cm = $metrics['confusion_matrix'];
      $d = $metrics['dataset'];
      $m = $metrics['model'];
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <div class="card p-5">
        <p class="stat-label">Akurasi</p>
        <p class="stat-value">{{ $pct($s['accuracy']) }}</p>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Prediksi benar dari seluruh data uji</p>
      </div>
      <div class="card p-5">
        <p class="stat-label">Presisi</p>
        <p class="stat-value">{{ $pct($s['precision']) }}</p>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Dari yang diblokir, berapa yang benar serangan</p>
      </div>
      <div class="card p-5">
        <p class="stat-label">Recall</p>
        <p class="stat-value">{{ $pct($s['recall']) }}</p>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Dari semua serangan, berapa yang tertangkap</p>
      </div>
      <div class="card p-5">
        <p class="stat-label">F1-score</p>
        <p class="stat-value">{{ $pct($s['f1']) }}</p>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Rata-rata harmonik presisi dan recall</p>
      </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
      <div class="card">
        <div class="card-header"><h3 class="card-title">Confusion matrix</h3></div>
        <div class="card-body">
          <table class="w-full border-collapse text-sm">
            <caption class="sr-only">Confusion matrix pada {{ $fmt($d['test_rows']) }} data uji</caption>
            <thead>
              <tr>
                <td></td>
                <th scope="col" class="pb-2 text-center font-medium text-slate-600 dark:text-slate-400">Prediksi normal</th>
                <th scope="col" class="pb-2 text-center font-medium text-slate-600 dark:text-slate-400">Prediksi serangan</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <th scope="row" class="pr-3 text-left font-medium text-slate-600 dark:text-slate-400">Aktual normal</th>
                <td class="border border-ok-line bg-ok-soft p-4 text-center">
                  <span class="block text-2xl font-semibold tabular-nums text-ok">{{ $fmt($cm['tn']) }}</span>
                  <span class="text-sm text-slate-700 dark:text-slate-300">benar diizinkan</span>
                </td>
                <td class="border border-slate-200 dark:border-amber-900/60 bg-amber-50 dark:bg-amber-950/50 p-4 text-center">
                  <span class="block text-2xl font-semibold tabular-nums text-amber-800 dark:text-amber-300">{{ $fmt($cm['fp']) }}</span>
                  <span class="text-sm text-slate-700 dark:text-slate-300">salah diblokir</span>
                </td>
              </tr>
              <tr>
                <th scope="row" class="pr-3 text-left font-medium text-slate-600 dark:text-slate-400">Aktual serangan</th>
                <td class="border border-danger-line bg-danger-soft p-4 text-center">
                  <span class="block text-2xl font-semibold tabular-nums text-danger-text">{{ $fmt($cm['fn']) }}</span>
                  <span class="text-sm text-slate-700 dark:text-slate-300">lolos tidak terdeteksi</span>
                </td>
                <td class="border border-ok-line bg-ok-soft p-4 text-center">
                  <span class="block text-2xl font-semibold tabular-nums text-ok">{{ $fmt($cm['tp']) }}</span>
                  <span class="text-sm text-slate-700 dark:text-slate-300">benar diblokir</span>
                </td>
              </tr>
            </tbody>
          </table>
          <p class="mt-4 text-sm text-slate-700 dark:text-slate-300">
            Dari {{ $fmt($d['test_rows']) }} data uji, {{ $fmt($cm['fp']) }} permintaan normal salah diblokir dan
            {{ $fmt($cm['fn']) }} serangan lolos. Kesalahan yang lebih sering adalah serangan yang lolos (false negative).
          </p>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h3 class="card-title">Dataset & konfigurasi</h3></div>
        <div class="card-body">
          <dl class="divide-y divide-slate-100 dark:divide-slate-800 text-sm">
            @foreach ([
              'Dataset' => collect($metrics['datasets'] ?? [])->map(fn ($x) => $x['name'] . ' (' . $fmt($x['rows']) . ')')->implode(', ') ?: 'SQLi + XSS',
              'Baris mentah' => $fmt($d['raw_rows']),
              'Setelah dibersihkan' => $fmt($d['clean_rows']) . ' (' . $fmt($d['removed_rows']) . ' kosong/duplikat dibuang)',
              'Komposisi' => $fmt($d['normal']) . ' normal · ' . $fmt($d['attack']) . ' serangan',
              'Pembagian data' => $fmt($d['train_rows']) . ' latih · ' . $fmt($d['test_rows']) . ' uji (stratified ' . (int) (100 - $m['test_size'] * 100) . '/' . (int) ($m['test_size'] * 100) . ')',
              'Vektorisasi' => $m['vectorizer'] . ', ' . $fmt($m['vocabulary_size']) . ' fitur',
              'Klasifikasi' => $m['classifier'] . ', ' . $m['n_estimators'] . ' pohon',
              'Random state' => $m['random_state'],
            ] as $k => $v)
              <div class="grid grid-cols-[10rem_1fr] gap-3 py-2.5">
                <dt class="text-slate-600 dark:text-slate-400">{{ $k }}</dt>
                <dd class="text-slate-900 dark:text-slate-100">{{ $v }}</dd>
              </div>
            @endforeach
          </dl>
          <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">
            @can('datasets.view')
              Tambah atau ubah data latih di halaman <a href="#datasets" class="font-medium text-blue-700 dark:text-blue-400 hover:underline">Dataset & pelatihan</a>.
            @endcan
            Setelah model dilatih ulang, metrik di halaman ini otomatis diperbarui.
          </p>
        </div>
      </div>
    </div>
  @endif

</section>
