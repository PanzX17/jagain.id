@php
  $canManage = Gate::allows('datasets.manage');
  $canTrain = Gate::allows('model.train');
  $maxMb = config('waf.dataset_max_mb');
@endphp
{{-- "Model AI" > "Dataset & pelatihan" (only rendered with datasets.view). --}}
<section data-view="datasets" data-title="Dataset & pelatihan" data-datasets hidden
  data-can-manage="{{ $canManage ? '1' : '0' }}" data-can-train="{{ $canTrain ? '1' : '0' }}">
  <div class="mb-6">
    <h2 class="text-xl">Dataset & pelatihan</h2>
    <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-400">
      Model dilatih dari gabungan semua dataset yang <strong class="font-medium text-slate-900 dark:text-slate-100">dipakai</strong>.
      Setelah menambah, mengubah, atau menghapus dataset, latih ulang model agar perubahan berlaku pada deteksi.
    </p>
  </div>

  {{-- Training --}}
  <div class="card mb-6">
    <div class="card-header flex-wrap">
      <h3 class="card-title">Pelatihan model</h3>
      @if ($canTrain)
        <button type="button" id="train-start" class="btn btn-primary btn-sm">
          <i data-lucide="play" aria-hidden="true"></i> <span data-label>Latih ulang model</span>
        </button>
      @endif
    </div>
    <div class="card-body space-y-4" aria-live="polite">
      <div id="retrain-notice" class="flex gap-2.5 rounded-md border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/70 px-3.5 py-3 text-sm text-amber-900 dark:text-amber-200" hidden>
        <i data-lucide="circle-alert" class="size-4 mt-0.5 shrink-0" aria-hidden="true"></i>
        <span>Dataset yang dipakai berubah sejak model terakhir dilatih. Deteksi masih memakai model lama sampai model dilatih ulang.</span>
      </div>
      <p id="training-status" class="text-sm text-slate-700 dark:text-slate-300">Memuat status…</p>
      <div id="training-result" class="text-sm" hidden></div>
      <details id="training-log-wrap" hidden>
        <summary class="cursor-pointer text-sm font-medium text-blue-700 dark:text-blue-400 hover:underline">Log pelatihan</summary>
        <pre id="training-log" class="code-block mt-3 max-h-72 whitespace-pre-wrap"></pre>
      </details>
    </div>
  </div>

  {{-- Registry --}}
  <div class="card">
    <div class="card-header">
      <h3 class="card-title">Daftar dataset</h3>
      <span id="datasets-summary" class="text-sm text-slate-600 dark:text-slate-400"></span>
    </div>
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Dataset</th>
            <th scope="col" class="text-right">Baris valid</th>
            <th scope="col" class="text-right">Normal</th>
            <th scope="col" class="text-right">Serangan</th>
            <th scope="col">Kolom</th>
            <th scope="col" class="text-right">Ukuran</th>
            <th scope="col">Dipakai</th>
            <th scope="col"><span class="sr-only">Aksi</span></th>
          </tr>
        </thead>
        <tbody id="datasets-body">
          <tr><td colspan="8" class="text-slate-600 dark:text-slate-400">Memuat…</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  @if ($canManage)
    <div class="mt-6 grid gap-6 xl:grid-cols-5">
      <div class="card xl:col-span-3" id="dataset-form-card">
        <div class="card-header">
          <h3 class="card-title" id="dataset-form-title">Tambah dataset</h3>
          <button type="button" id="dataset-form-cancel" class="btn btn-ghost btn-sm" hidden>Batal ubah</button>
        </div>
        <form id="dataset-form" class="card-body grid gap-4 md:grid-cols-2" novalidate>
          <input type="hidden" name="id" value="">
          <div class="md:col-span-2">
            <label for="ds-file" class="field-label">File CSV</label>
            <input id="ds-file" name="file" type="file" accept=".csv,text/csv"
              class="block w-full text-sm text-slate-700 dark:text-slate-300 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-slate-300 dark:file:border-slate-700 file:bg-white dark:file:bg-slate-800 file:px-4 file:text-sm file:font-medium file:text-slate-800 dark:file:text-slate-100 hover:file:bg-slate-100 dark:hover:file:bg-slate-700">
            <p class="field-hint" id="ds-file-hint">Maksimal {{ $maxMb }} MB. Cukup pilih file, kolom dikenali otomatis.</p>
          </div>
          <div class="md:col-span-2">
            <label for="ds-default-label" class="field-label">Jika file tidak punya kolom label, isinya adalah</label>
            <select id="ds-default-label" name="default_label" class="input">
              <option value="1">Payload serangan</option>
              <option value="0">Teks normal (bukan serangan)</option>
            </select>
            <p class="field-hint">Diabaikan bila file sudah punya kolom label berisi 0 atau 1.</p>
          </div>
          <div class="md:col-span-2">
            <label class="flex items-center gap-2 text-sm text-slate-800 dark:text-slate-200 cursor-pointer">
              <input type="checkbox" name="merge_labels" value="1" class="size-4 rounded border-slate-300 dark:border-slate-600 accent-blue-700 dark:accent-blue-500">
              Label selain normal dianggap serangan
            </label>
            <p class="field-hint">Untuk label berupa jenis serangan (1, 3, 4) atau kata (sqli, anom). Nilai 0, normal, dan benign tetap normal.</p>
          </div>
          @if ($canTrain)
            <label class="md:col-span-2 flex items-center gap-2 text-sm text-slate-800 dark:text-slate-200 cursor-pointer">
              <input type="checkbox" id="ds-retrain" checked class="size-4 rounded border-slate-300 dark:border-slate-600 accent-blue-700 dark:accent-blue-500">
              Latih dan uji ulang model setelah diunggah
            </label>
          @endif
          <details id="ds-advanced" class="md:col-span-2">
            <summary class="cursor-pointer text-sm font-medium text-blue-700 dark:text-blue-400 hover:underline">Pengaturan lanjutan (opsional)</summary>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
          <div>
            <label for="ds-name" class="field-label">Nama</label>
            <input id="ds-name" name="name" type="text" class="input" placeholder="Diambil dari nama file">
          </div>
          <div>
            <label for="ds-category" class="field-label">Jenis serangan <span class="font-normal text-slate-600 dark:text-slate-400">(opsional)</span></label>
            <input id="ds-category" name="category" type="text" class="input" list="ds-category-list" placeholder="SQL Injection">
            <datalist id="ds-category-list">
              <option value="SQL Injection"><option value="Cross-Site Scripting (XSS)"><option value="Path Traversal">
              <option value="Command Injection"><option value="Trafik normal"><option value="Campuran">
            </datalist>
          </div>
          <div>
            <label for="ds-text" class="field-label">Kolom teks / payload</label>
            <select id="ds-text" name="text_column" class="input"><option value="">Otomatis</option></select>
          </div>
          <div>
            <label for="ds-label" class="field-label">Kolom label (0/1)</label>
            <select id="ds-label" name="label_column" class="input"><option value="">Otomatis</option></select>
          </div>
          <div class="md:col-span-2">
            <label for="ds-desc" class="field-label">Keterangan <span class="font-normal text-slate-600 dark:text-slate-400">(opsional)</span></label>
            <textarea id="ds-desc" name="description" rows="2" class="input" placeholder="Sumber data, tanggal pengambilan, lisensi"></textarea>
          </div>
          <label class="md:col-span-2 flex items-center gap-2 text-sm text-slate-800 dark:text-slate-200 cursor-pointer">
            <input type="checkbox" name="enabled" value="1" checked class="size-4 rounded border-slate-300 dark:border-slate-600 accent-blue-700 dark:accent-blue-500">
            Pakai dataset ini saat melatih model
          </label>
            </div>
          </details>
          <div id="ds-error" role="alert" class="md:col-span-2 flex gap-2.5 rounded-md border border-danger-line bg-danger-soft px-3.5 py-3 text-sm text-danger-text" hidden></div>
          <div class="md:col-span-2">
            <button type="submit" class="btn btn-primary">
              <i data-lucide="upload" aria-hidden="true"></i> <span data-label>Unggah dataset</span>
            </button>
          </div>
        </form>
      </div>

      <div class="card card-body xl:col-span-2 text-sm">
        <h3 class="font-semibold">Format file</h3>
        <p class="mt-2 text-slate-700 dark:text-slate-300">Daftar payload saja, satu per baris:</p>
        <pre class="code-block mt-1.5">payload
ls -la; cat /etc/passwd
&amp;&amp; whoami</pre>
        <p class="mt-3 text-slate-700 dark:text-slate-300">Atau campuran dengan label (<code class="text-slate-900 dark:text-slate-100">0</code> = normal, <code class="text-slate-900 dark:text-slate-100">1</code> = serangan):</p>
        <pre class="code-block mt-1.5">payload,label
"&amp;&amp; whoami",1
"laporan bulan oktober",0</pre>
        <ul class="mt-3 list-disc space-y-1.5 pl-5 text-slate-700 dark:text-slate-300">
          <li>Simpan sebagai CSV UTF-8 dengan pemisah koma.</li>
          <li>Baris kosong dan duplikat dibuang saat pelatihan.</li>
          <li>Sertakan juga contoh normal, supaya model tidak memblokir trafik biasa.</li>
        </ul>
      </div>
    </div>
  @endif

  <dialog id="dataset-preview" class="m-auto w-[min(56rem,calc(100vw-2rem))] rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-0 text-slate-900 dark:text-slate-100 backdrop:bg-slate-900/50">
    <div class="card-header">
      <h3 class="card-title" id="dataset-preview-title">Pratinjau</h3>
      <button type="button" class="btn btn-ghost btn-sm" data-close-dialog>Tutup</button>
    </div>
    <div class="max-h-[70vh] overflow-auto">
      <table class="data-table">
        <thead><tr><th scope="col" class="w-12">#</th><th scope="col" id="dataset-preview-text">Teks</th><th scope="col" id="dataset-preview-label">Label</th></tr></thead>
        <tbody id="dataset-preview-body"></tbody>
      </table>
    </div>
  </dialog>
</section>
