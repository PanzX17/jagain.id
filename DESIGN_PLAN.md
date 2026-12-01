# DESIGN_PLAN.md — Rancangan Menu Turunan (Tree Submenu Gaya Gambar 2) & Penggabungan "Hubungkan Website"

Dokumen ini adalah spesifikasi teknis dan visual untuk **Claude Code** guna memperbaiki struktur menu sidebar yang membingungkan (di mana klik **`Website terhubung` / `Daftarkan website`** malah melompat ke **`Integrasi API`**) serta menerapkan desain **Tree Submenu (Menu Turunan Bergaris Pohon)** sesuai gambar referensi ke-2.

---

## 1. Akar Masalah Saat Ini (Kenapa Klik "Website Terhubung" Malah ke "Integrasi API"?)

1. **Dua Menu Sidebar Menuju Satu Halaman yang Sama (`data-view="docs"`):**
   - Di `resources/views/dashboard.blade.php`, terdapat menu **`Integrasi API`** (`data-nav="docs"`) **DAN** grup **`Website terhubung`** yang berisi link `#connected-sites`.
   - Padahal `#connected-sites` hanyalah elemen langkah ke-2 di dalam halaman `resources/views/dashboard/docs.blade.php` (`data-view="docs"`).
   - Akibatnya, di `resources/js/app.js` (baris 232–241), saat pengguna mengklik `Daftarkan website` (`#connected-sites`), router mendeteksi bahwa elemen tersebut berada di dalam `data-view="docs"`, lalu memindahkan highlight aktif (`aria-current="page"`) ke tombol **`Integrasi API`**. Ini membuat pengguna bingung karena menu yang diklik dan menu yang menyala berbeda.

---

## 2. Solusi Arsitektur Navigasi: Gabungkan ke Dalam Satu Induk "Hubungkan website"

Hapus menu `Integrasi API` yang berdiri sendiri, lalu **satukan seluruh fiturnya sebagai sub-menu (turunan) di dalam menu induk `Hubungkan website`**.

Selain itu, pisahkan juga halaman `Evaluasi model` yang saat ini terlalu panjang (karena digabung dengan `Dataset pelatihan`) menjadi menu induk **`Model AI`** dengan 2 turunan.

### Struktur Sidebar Baru:

```text
UTAMA
  [⊞] Dashboard                    (#overview)
  [⌖] Inspeksi trafik              (#inspect)
  [📜] Log forensik                 (#logs)            [Badge jumlah blokir 24 jam]

WORKSPACE
  [🌐] Hubungkan website          ^  (Menu Induk Tree / Collapsible)
   │
   ├── Kelola website & API key     (#sites-keys)      [Form daftar web + tabel API key]
   ├── Panduan & middleware    >    (#sites-guide)     [Cara online + snippet Laravel/PHP/Express/Flask]
   └── Uji & referensi API          (#sites-reference) [Tes cURL ping/attack + tabel endpoint & status]

  [📊] Model AI                   ^  (Menu Induk Tree / Collapsible)
   │
   ├── Evaluasi & metrik            (#model)           [Akurasi 99,49%, Confusion Matrix, konfigurasi]
   └── Dataset & pelatihan          (#datasets)        [Daftar CSV, upload dataset, & latih ulang model]

  [👥] Pengguna & akses             (#users)
```

> **Catatan Penting tentang Perilaku Sub-Menu:**
> Setiap sub-menu di atas (`#sites-keys`, `#sites-guide`, `#sites-reference`, `#model`, `#datasets`) harus bekerja sebagai **view mandiri (`<section data-view="...">`)** atau sub-panel yang hanya menampilkan bagian tersebut (bukan scroll panjang dalam satu halaman raksasa), dan **highlight aktif (`aria-current="page"`) harus menyala tepat pada item anak (sub-menu) yang diklik!**

---

## 3. Spesifikasi Desain Visual Tree Submenu (Persis Gambar Referensi ke-2)

Perhatikan detail visual dari gambar referensi ke-2 (`Courses ^` ➔ `Product Management`, `Fashion Photo >`, `Fashion Buyer`, `UI/UX Designer`):

```text
┌──────────────────────────────────────────┐
│  [🌐]  Hubungkan website              ^  │  <-- Induk saat terbuka (rounded-xl, bg-white/10)
└──────────────────────────────────────────┘
    │
    ├──  Kelola website & API key
    │    ┌─────────────────────────────────┐
    ├──  │ Panduan & middleware          > │  <-- Anak saat AKTIF (rounded-xl, bg-white/16,
    │    └─────────────────────────────────┘      teks putih tebal + ikon chevron-right `>`)
    └──  Uji & referensi API
```

### Rincian CSS di `resources/css/app.css`:

1. **Tombol Induk (`.sb-group-btn`):**
   - Memiliki ikon di kiri (`20px`), teks label (`font-semibold`), dan chevron di kanan (`.sb-chevron`).
   - Saat grup terbuka (`aria-expanded="true"`): chevron menghadap ke atas (`rotate(180deg)`) dan apabila salah satu anaknya sedang aktif (`[data-nav-group][data-has-active] .sb-group-btn`), tombol induk memiliki latar halus (`background: rgb(255 255 255 / 0.09); color: #fff;`).
2. **Garis Pohon Vertikal & Cabang Horizontal (`.sb-sublist` & `.sb-sublist > li`):**
   - **Hapus `.sb-subdot` (titik bulat di depan sub-menu).**
   - Pada `.sb-sublist`:
     - Beri `position: relative; margin: 6px 0 8px 23px; padding-left: 14px;` (posisi `23px` tepat berada di bawah titik tengah ikon menu induk!).
     - Buat garis vertikal pohon dengan `border-left: 1.5px solid rgb(255 255 255 / 0.18);` (atau lewat `::before` dari atas sampai tengah item terakhir agar berhenti rapi di cabang terakhir `└──`).
   - Pada setiap `.sb-sublist > li`:
     - Beri `position: relative;` dan tambahkan garis cabang horizontal pendek (`::before`):
       ```css
       .sb-sublist > li { position: relative; }
       .sb-sublist > li::before {
           content: '';
           position: absolute;
           left: -14px;
           top: 50%;
           width: 10px;
           height: 1.5px;
           background: rgb(255 255 255 / 0.18);
       }
       ```
3. **Item Sub-Menu (`.sb-sublink`):**
   - Tanpa ikon kiri dan tanpa titik bulat.
   - Ukuran & tipografi: `display: flex; align-items: center; justify-content: space-between; min-height: 38px; padding: 0 12px; border-radius: 10px; font-size: 13.5px; font-weight: 500; color: rgb(255 255 255 / 0.68); transition: all .15s;`.
   - Saat *hover*: `color: #fff; background: rgb(255 255 255 / 0.06);`.
   - **Saat AKTIF (`.sb-sublink[aria-current='page']`):**
     - Latar kotak pill menonjol: `background: rgb(255 255 255 / 0.16); border: 1px solid rgb(255 255 255 / 0.24); color: #fff; font-weight: 600;`
     - Menampilkan ikon panah kanan kecil (`<i data-lucide="chevron-right" class="sb-subarrow"></i>`, `width: 15px; height: 15px;`) di sisi kanan item yang aktif, **persis seperti item `Fashion Photo >` pada Gambar 2!**
     - Sembunyikan `.sb-subarrow` pada item yang tidak aktif (`.sb-subarrow { opacity: 0; transform: translateX(-3px); transition: all .15s; }` dan `.sb-sublink[aria-current='page'] .sb-subarrow { opacity: 1; transform: translateX(0); }`).

---

## 4. Pemecahan Konten Halaman `docs.blade.php` & `model.blade.php`

Agar setiap sub-menu yang diklik langsung membuka tampilan yang fokus, rapi, dan tidak membuat pengguna harus *scroll* panjang mencari bagian:

### A. Pecah `Integrasi API` menjadi 3 Sub-View di bawah Induk `Hubungkan website`:
1. **`data-view="sites-keys"` (`Kelola website & API key`):**
   - Menampilkan:
     - Kartu **Daftarkan website & buat API key** (form input Nama Website + Domain + tombol `Buat API key`, kotak kunci baru `#client-new-key`, dan tabel daftar website terdaftar `#clients-body`).
     - Ringkasan alur singkat 5 langkah (*Cara kerja*).
2. **`data-view="sites-guide"` (`Panduan & middleware`):**
   - Menampilkan:
     - Kartu **1. Online-kan jagain.id** (Tab `Uji coba (tunnel)` & `Produksi (VPS)`).
     - Kartu **2. Simpan URL & kunci di website Anda** (Blok `.env` `JAGAIN_URL` & `JAGAIN_API_KEY`).
     - Kartu **3. Pasang middleware** (Tab kode `Laravel`, `PHP / WordPress`, `Node.js Express`, `Python Flask`).
3. **`data-view="sites-reference"` (`Uji & referensi API`):**
   - Menampilkan:
     - Kartu **Uji koneksi & serangan percobaan** (Perintah `curl /api/v1/ping` dan simulasi serangan).
     - Kartu **Referensi endpoint** (`GET /api/v1/ping`, `POST /api/v1/inspect-traffic`, `POST /api/v1/scan`, contoh JSON respons, dan kode status HTTP) + catatan produksi.

*(Backward compatibility: Jika ada link lama di dalam teks yang mengarah ke `#docs` atau `#connected-sites`, arahkan otomatis di `app.js` ke `sites-keys` agar tidak ada link yang rusak).*

### B. Pisahkan `Evaluasi model` & `Dataset pelatihan` di bawah Induk `Model AI`:
1. **`data-view="model"` (`Evaluasi & metrik`):**
   - Menampilkan 4 kartu skor (`Akurasi`, `Presisi`, `Recall`, `F1-score`), `Confusion matrix`, dan `Dataset & konfigurasi`.
2. **`data-view="datasets"` (`Dataset & pelatihan`):**
   - Ubah `<div id="datasets" data-datasets ...>` di `resources/views/dashboard/datasets.blade.php` menjadi `<section data-view="datasets" data-title="Dataset & pelatihan" data-datasets hidden ...>` mandiri!
   - Menampilkan kartu `Pelatihan model` (tombol `Latih ulang model` + log pelatihan), tabel `Daftar dataset`, dan form `Tambah dataset` CSV.

---

## 5. Checklist Tugas untuk Claude Code

1. **[ ] Langkah 1 — Struktur Sidebar di `resources/views/dashboard.blade.php`:**
   - Hapus item tunggal `Integrasi API` dan grup dinamis `Website terhubung` yang lama.
   - Buat sistem grup bertingkat (*Tree Groups*) di sidebar untuk **`Hubungkan website`** (berisi 3 sub-menu: `Kelola website & API key`, `Panduan & middleware`, `Uji & referensi API`) dan **`Model AI`** (berisi 2 sub-menu: `Evaluasi & metrik`, `Dataset & pelatihan`).
   - Tambahkan ikon `chevron-right` (`.sb-subarrow`) di sisi kanan setiap `.sb-sublink`.
2. **[ ] Langkah 2 — Styling Tree Submenu di `resources/css/app.css`:**
   - Implementasikan garis pohon vertikal (`.sb-sublist`) dan garis cabang horizontal (`.sb-sublist > li::before`) di bawah ikon menu induk.
   - Implementasikan style `.sb-sublink[aria-current='page']` dengan pill kotak membulat dan panah kanan `.sb-subarrow` persis seperti Gambar 2.
3. **[ ] Langkah 3 — Pisahkan Section View di `docs.blade.php`, `model.blade.php`, & `datasets.blade.php`:**
   - Jadikan `sites-keys`, `sites-guide`, `sites-reference`, `model`, dan `datasets` sebagai `<section data-view="...">` masing-masing agar halaman tidak menumpuk ke bawah.
4. **[ ] Langkah 4 — Perbarui Router & Highlight di `resources/js/app.js`:**
   - Pastikan `showView(id)` memberi `aria-current="page"` pada `.sb-sublink[data-nav="${id}"]`, membuka grup induknya (`setGroupOpen(group, true, false)`), dan memberi atribut `data-has-active` pada grup induk yang memiliki sub-menu aktif.
   - Petakan alias hash lama (`docs` / `connected-sites` ➔ `sites-keys`) agar semua link internal dan pengujian tetap berjalan.
   - Hapus fungsi `loadSites()` yang dulu menaruh daftar website di sidebar (karena daftar website sudah tampil lengkap di tabel `Kelola website & API key`).
5. **[ ] Langkah 5 — Build & Test (`npm run build` & `php artisan test`):**
   - Jalankan `npm run build` dan `php artisan test` untuk memastikan semua 12 test lulus.
