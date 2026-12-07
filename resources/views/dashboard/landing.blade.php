{{-- ═══ Kontak beranda & pesan masuk ═══ --}}
<section data-view="landing-contact" data-title="Kelola beranda" data-landing-cms hidden>
  <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h2 class="text-xl">Alamat, email & pesan beranda</h2>
      <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-400">
        Atur informasi kontak yang tampil di halaman Beranda publik serta baca pesan yang dikirim pengunjung.
      </p>
    </div>
    <a href="{{ route('landing') }}#kontak" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
      <i data-lucide="globe" aria-hidden="true"></i> Lihat beranda
    </a>
  </div>

  <div class="card mb-6">
    <div class="card-header">
      <h3 class="card-title">Informasi kontak & lokasi</h3>
    </div>
    <form id="landing-contact-form" class="card-body grid gap-4 md:grid-cols-3" novalidate>
      <div>
        <label for="lc-email" class="field-label">Email kontak</label>
        <input id="lc-email" name="email" type="email" class="input" placeholder="keamanan@jagain.id" maxlength="150">
        <p class="field-hint">Ditampilkan sebagai tautan email di bagian Kontak beranda.</p>
      </div>
      <div>
        <label for="lc-phone" class="field-label">Telepon / WhatsApp <span class="font-normal text-slate-600 dark:text-slate-400">(opsional)</span></label>
        <input id="lc-phone" name="phone" type="text" class="input" placeholder="+62 812-3456-7890" maxlength="50">
        <p class="field-hint">Kosongkan bila tidak ingin menampilkan nomor telepon.</p>
      </div>
      <div>
        <label for="lc-location" class="field-label">Alamat / lokasi</label>
        <input id="lc-location" name="location" type="text" class="input" placeholder="Gedung Teknologi Informasi, Pekanbaru" maxlength="200">
        <p class="field-hint">Lokasi organisasi, kampus, atau kantor operasional.</p>
      </div>
      <p id="lc-error" class="field-error md:col-span-3" hidden></p>
      <div class="md:col-span-3">
        <button type="submit" class="btn btn-primary">
          <i data-lucide="check" aria-hidden="true"></i> <span data-label>Simpan kontak & alamat</span>
        </button>
      </div>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <h3 class="card-title">Pesan masuk dari formulir kontak beranda</h3>
      <span id="landing-messages-count" class="text-sm text-slate-600 dark:text-slate-400"></span>
    </div>
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Pengirim</th>
            <th scope="col" class="min-w-64">Pesan</th>
            <th scope="col">IP</th>
            <th scope="col"><span class="sr-only">Aksi</span></th>
          </tr>
        </thead>
        <tbody id="landing-messages-body">
          <tr><td colspan="5" class="text-slate-600 dark:text-slate-400">Memuat…</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</section>
