{{-- ═══ Sub-view 1: Alamat, email & pesan kontak beranda ═══ --}}
<section data-view="landing-contact" data-title="Alamat, email & pesan" data-landing-cms hidden>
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

{{-- ═══ Sub-view 2: Testimoni & proyek beranda ═══ --}}
<section data-view="landing-testimonials" data-title="Testimoni & proyek" hidden>
  <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h2 class="text-xl">Testimoni & proyek beranda</h2>
      <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-400">
        Kelola daftar testimoni pengguna dan portofolio proyek/website yang ditampilkan di halaman Beranda publik.
      </p>
    </div>
    <a href="{{ route('landing') }}#proyek" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
      <i data-lucide="globe" aria-hidden="true"></i> Lihat beranda
    </a>
  </div>

  {{-- Testimonials --}}
  <div class="grid gap-6 xl:grid-cols-5">
    <div class="card xl:col-span-3">
      <div class="card-header">
        <h3 class="card-title">Daftar testimoni</h3>
        <span id="testimonials-count" class="text-sm text-slate-600 dark:text-slate-400"></span>
      </div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Pemberi testimoni</th>
              <th scope="col" class="min-w-64">Kutipan</th>
              <th scope="col"><span class="sr-only">Aksi</span></th>
            </tr>
          </thead>
          <tbody id="testimonials-body">
            <tr><td colspan="3" class="text-slate-600 dark:text-slate-400">Memuat…</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card xl:col-span-2" id="testimonial-form-card">
      <div class="card-header">
        <h3 class="card-title" id="testimonial-form-title">Tambah testimoni</h3>
        <button type="button" id="testimonial-form-cancel" class="btn btn-ghost btn-sm" hidden>Batal ubah</button>
      </div>
      <form id="testimonial-form" class="card-body space-y-4" novalidate>
        <input type="hidden" name="id" value="">
        <div>
          <label for="tm-name" class="field-label">Nama lengkap</label>
          <input id="tm-name" name="name" type="text" class="input" placeholder="Dr. Hendra Wijaya" maxlength="100" required>
        </div>
        <div>
          <label for="tm-role" class="field-label">Jabatan & organisasi</label>
          <input id="tm-role" name="role" type="text" class="input" placeholder="Kepala Puskom · Universitas" maxlength="120" required>
        </div>
        <div>
          <label for="tm-quote" class="field-label">Kutipan testimoni</label>
          <textarea id="tm-quote" name="quote" rows="4" class="input" placeholder="Sejak memasang middleware jagain.id, percobaan SQL Injection pada portal akademik langsung terblokir otomatis." maxlength="600" required></textarea>
        </div>
        <p id="tm-error" class="field-error" hidden></p>
        <button type="submit" class="btn btn-primary w-full">
          <i data-lucide="check" aria-hidden="true"></i> <span data-label>Simpan testimoni</span>
        </button>
      </form>
    </div>
  </div>

  {{-- Projects --}}
  <div class="mt-8 grid gap-6 xl:grid-cols-5">
    <div class="card xl:col-span-3">
      <div class="card-header">
        <h3 class="card-title">Daftar proyek / website yang dilindungi</h3>
        <span id="projects-count" class="text-sm text-slate-600 dark:text-slate-400"></span>
      </div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Nama proyek / website</th>
              <th scope="col">Kategori</th>
              <th scope="col">Tahun</th>
              <th scope="col"><span class="sr-only">Aksi</span></th>
            </tr>
          </thead>
          <tbody id="projects-body">
            <tr><td colspan="4" class="text-slate-600 dark:text-slate-400">Memuat…</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card xl:col-span-2" id="project-form-card">
      <div class="card-header">
        <h3 class="card-title" id="project-form-title">Tambah proyek</h3>
        <button type="button" id="project-form-cancel" class="btn btn-ghost btn-sm" hidden>Batal ubah</button>
      </div>
      <form id="project-form" class="card-body space-y-4" novalidate>
        <input type="hidden" name="id" value="">
        <div>
          <label for="pj-name" class="field-label">Nama proyek / website</label>
          <input id="pj-name" name="name" type="text" class="input" placeholder="Portal SIAKAD Kampus" maxlength="120" required>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label for="pj-category" class="field-label">Kategori</label>
            <input id="pj-category" name="category" type="text" class="input" placeholder="Sistem Akademik" maxlength="100" required>
          </div>
          <div>
            <label for="pj-year" class="field-label">Tahun</label>
            <input id="pj-year" name="year" type="text" class="input" placeholder="2026" maxlength="20" required>
          </div>
        </div>
        <div>
          <label for="pj-icon" class="field-label">Ikon kartu</label>
          <select id="pj-icon" name="icon" class="input">
            <option value="globe">Globe (Website Umum)</option>
            <option value="shield-check">Perisai (Portal Keamanan)</option>
            <option value="plug">Steker (API / Microservice)</option>
            <option value="chart-column">Grafik (Dashboard Analitik)</option>
            <option value="database">Database (Sistem Data)</option>
            <option value="code-xml">Kode (Aplikasi Web)</option>
          </select>
        </div>
        <p id="pj-error" class="field-error" hidden></p>
        <button type="submit" class="btn btn-primary w-full">
          <i data-lucide="check" aria-hidden="true"></i> <span data-label>Simpan proyek</span>
        </button>
      </form>
    </div>
  </div>
</section>
