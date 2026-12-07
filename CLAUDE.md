# CLAUDE.md — Panduan Arsitektur jagain.id

> Sinkron dengan [`AGENT.md`](./AGENT.md). Audit cleanup versi lama (role switcher palsu, tab Settings/Radar, angka hardcoded, dll.) **sudah selesai**; jangan dikembalikan.
>
> **GAYA VISUAL SAAT INI: Forest Glass** (intro screen sekali per sesi, sidebar kaca yang bisa diciutkan, palet hijau/mint dengan latar gradasi).
>
> **Tree Submenu (selesai, lihat [`DESIGN_PLAN.md`](./DESIGN_PLAN.md)):** grup "Hubungkan website" (`#sites-keys`, `#sites-guide`, `#sites-reference`, semuanya di `docs.blade.php`), "Model AI" (`#model`, `#datasets`), dan "Kelola beranda" (`#landing-contact`, `#landing-testimonials`, di `landing.blade.php`). Hash lama `#docs` / `#connected-sites` dialihkan ke `#sites-keys` di `app.js`.

## 1. Ringkasan

**jagain.id** adalah Web Application Firewall berbasis machine learning (TF-IDF 5.000 fitur + Random Forest 100 pohon) untuk mendeteksi SQL Injection, XSS, dan Path Traversal.

| Komponen | Teknologi | Lokasi |
| :--- | :--- | :--- |
| Web, dashboard, API gateway | Laravel 11 (PHP 8.2) | `:8000` |
| Inference | FastAPI + Uvicorn (`backend/main.py`) | `127.0.0.1:5000` |
| Database | MySQL `cyber_waf` | `scan_histories`, `users`, `sessions` |
| Frontend | Blade + Tailwind v4 + Chart.js + Lucide, **dibundel Vite** (tanpa CDN) | `resources/css/app.css`, `resources/js/app.js` |

## 2. Peta file

```text
config/waf.php                    # URL FastAPI, WAF_API_KEY, peran & permission RBAC (sumber tunggal)
app/Providers/AppServiceProvider  # Gate per permission dari config/waf.php
app/Services/WafScanner.php       # normalize (urldecode 2x) -> FastAPI /predict -> fallback regex -> simpan log
                                  # inspectRequest memeriksa path+query+body (BUKAN skema/host: URL penuh memicu false positive)
app/Services/DatasetManager.php   # validasi CSV, simpan ke Dataset/, tulis Dataset/manifest.json (dibaca train.py)
app/Services/ModelTrainer.php     # jalankan backend/train.py di latar belakang; status di storage/app/training/
app/Http/Controllers/
  WafController.php               # index, scan, inspect, apiScan, apiInspect, stats, health
  LogController.php               # list (filter+paginasi), export CSV, clear
  UserController.php              # tambah user, ubah peran/status (admin)
  DatasetController.php           # CRUD dataset, pratinjau, unduh, mulai/status pelatihan
  ApiClientController.php         # website terhubung: buat API key (sekali tampil, disimpan sha256), aktif/nonaktif, hapus
  LandingController.php           # beranda publik (GET /, POST /contact) + CMS Kelola beranda (/app/landing*)
  AuthController.php              # login (status harus active, throttle 5/menit), logout
app/Http/Middleware/VerifyWafApiKey.php   # header X-API-Key untuk /api/v1/*
backend/main.py | train.py | evaluate.py  # inference (+POST /reload dari localhost), pelatihan, metrik -> models/metrics.json
backend/dataset_loader.py                 # baca manifest & gabungkan dataset (dipakai train.py dan evaluate.py)
resources/snippets/*.txt                  # contoh middleware & deploy yang ditampilkan di halaman Integrasi API
deploy/                                   # jagain-id.service (systemd) & nginx.conf
resources/views/layouts/base.blade.php
resources/views/auth/login.blade.php
resources/views/landing.blade.php         # landing page publik (merender kontak, proyek & testimoni dari storage/app/landing.json)
resources/views/dashboard.blade.php       # shell: sidebar, header, router hash
resources/views/dashboard/{overview,inspect,logs,datasets,model,docs,landing,users}.blade.php
tests/Feature/WafTest.php
```

## 3. Rute

- **Publik**: `GET /` = landing page (`LandingController`, `landing.blade.php`, aset terpisah `resources/css/landing.css` + `resources/js/landing.js` tanpa Tailwind), `POST /contact` (throttle 5/menit, disimpan ke tabel `contact_messages`, tidak dikirim email). Kontak, testimoni, dan daftar proyek di halaman dibaca dari `storage/app/landing.json` (fallback ke `config/landing.php`).
- **Dashboard (session + CSRF, `auth`)**: `GET /dashboard`, `GET /app/health`, `GET /app/stats`, `POST /app/scan`, `POST /app/inspect`, `GET /app/logs`, `GET /app/logs/export`, `DELETE /app/logs`, `POST /app/users`, `PATCH /app/users/{user}`. Masing-masing dijaga `->can('<permission>')`.
- **Dataset & pelatihan**: `GET|POST /app/datasets`, `POST|DELETE /app/datasets/{id}` (POST = update, bisa multipart), `GET /app/datasets/{id}/preview|download`, `GET|POST /app/training`.
- **Website terhubung**: `GET|POST /app/api-clients`, `PATCH|DELETE /app/api-clients/{id}`.
- **Kelola beranda (CMS, `landing.manage`)**: `GET /app/landing`, `PUT /app/landing/contact`, `POST /app/landing/testimonials`, `DELETE /app/landing/testimonials/{id}`, `POST /app/landing/projects`, `DELETE /app/landing/projects/{id}`, `DELETE /app/landing/messages/{message}`.
- **API publik untuk website lain**: `GET /api/v1/ping`, `POST /api/v1/scan`, `POST /api/v1/inspect-traffic`. Header `X-API-Key` = kunci per website (tabel `api_clients`) atau `WAF_API_KEY`. Tanpa kunci sama sekali hanya boleh saat `APP_ENV=local` dan belum ada website terdaftar. Rate limit `WAF_API_RATE` (default 600/menit) per website.

Setiap hasil memiliki `engine`: `model` (Random Forest) atau `heuristic` (regex cadangan saat FastAPI mati). Keyakinan heuristik ditampilkan "n/a" karena bukan probabilitas.

## 4. RBAC

Hanya dua peran: `admin` (semua fitur) dan `user` (Dashboard, Log forensik, Hubungkan website). Pendaftaran terbuka di `/register` selalu membuat `user`. Didefinisikan di `config/waf.php` → `permissions`; menu, tombol, rute, dan matriks "Pengguna & akses" membaca array ini.

**Isolasi data (jangan dilonggarkan):** setiap akun, **termasuk admin**, hanya melihat website, API key, log, pengunjung, dan blokir miliknya (`ScanHistory::visibleTo`, `ApiClient::ownedBy`/`isOwnedBy`; milik orang lain = 404). Log tanpa pemilik (kunci global, data contoh) dan website tanpa pemilik dikelola admin. "Hapus semua log" hanya menghapus milik sendiri. Admin mengelola pelanggan lewat angka agregat saja (website terpakai, total request, aktivitas, paket, status). Batas website mengikuti paket di `config/waf.php` → `plans` dan berlaku langsung saat paket diganti (`ApiClient::enforcePlan`). Akun yang dinonaktifkan ikut mematikan API key miliknya. Admin tidak bisa mengubah peran/menonaktifkan dirinya sendiri.

## Pemantauan & blokir pengunjung

- Middleware website mengirim `track`, `device_id` (cookie `jagain_device`), `user_agent`, `owner_token` ke `/api/v1/inspect-traffic`; bila balasan berisi `page`, website menampilkannya dengan `page_status`. Tanpa `track`, perilaku lama (tanpa blokir).
- `app/Services/VisitorGuard.php`: serangan >= `block_after`/10 menit atau login >= `login_limit`/5 menit -> blokir 30 menit, mengulang dalam 7 hari -> tetap; > `rate_limit`/menit -> dibatasi 10 menit. Ambang diatur per website. Blokir default per perangkat (bukan seluruh IP, karena NAT). Perangkat pemilik (link `?jagain_owner=`) tidak pernah diblokir.
- Serangan pada form login (`decoy: true`): middleware mengganti isi field dengan nilai acak lalu meneruskan, sehingga aplikasi menampilkan pesan gagal masuk aslinya. Setelah ambang blokir tercapai barulah halaman blokir tampil.
- Daftar aman (`ip_blocks.kind = allow`) tidak pernah diblokir otomatis; aturan perangkat mengalahkan aturan IP.
- Server produksi di balik NAT: semua pengunjung tampak sebagai `10.10.0.1` sampai penyedia meneruskan IP asli.
- Halaman blokir bergaya terminal yang meledek: `resources/views/blockpage.blade.php` (tanpa aset eksternal).
- UI: pilihan website + tab "Pengunjung & blokir" di Log forensik, kartu kondisi website di Dashboard, pop-up peringatan (`resources/js/monitor.js`, `SiteMonitorController`).
- Status down butuh penjadwal: `php artisan schedule:work` (lokal) atau cron `* * * * * php artisan schedule:run` (server). Docker sudah menjalankannya di `deploy/docker/start.sh`.
- Halaman `login`/`dashboard` jagain.id sendiri tidak pernah kena blokir pengunjung.

**Uji Keamanan Website** (admin): riwayat disimpan per akun dan satu baris per domain; memindai domain yang sama lagi memperbarui baris itu (`scan_count`, `previous_summary`). **Langganan hanya simulasi** (`PlanController`): jangan menambah kolom kartu, rekening, atau QRIS; selalu tampilkan keterangan simulasi. **Login Google** (`GoogleAuthController`, Socialite) aktif bila `GOOGLE_CLIENT_ID`/`SECRET` terisi; admin tidak bisa masuk lewat Google.

## 5. Prinsip desain UI (jangan dilanggar)

- Palet **Forest** (lihat `:root` di `app.css`): `--green #0b2f2a`, `--green2 #14594d`, `--mint #a8f0dc`, aksen `--accent #e8553a` (hanya badge/titik peringatan di sidebar). Latar halaman `--page-bg` gradasi mint `#e9f6ef` → krem `#f3f1ea` → peach `#f8e9de` (dark: hijau sangat gelap). Skala `slate-*` dipetakan ke `--n-*` (netral kehijauan) dan `blue-*` dipetakan ke hijau brand, jadi di view cukup pakai kelas `slate-*`/`blue-*` biasa. Merah/hijau/amber hanya untuk status.
- Kartu: putih, sudut 20px, shadow lembut. `.card-lift` (naik 5px saat hover) hanya untuk kartu tampilan di Ringkasan, bukan kartu berisi form/tabel.
- Sidebar kaca (`.sb-*` di `app.css`): 268px / 72px (ciut, `html[data-sidebar]`, disimpan di `localStorage` `jagain-sidebar`; di bawah 640px selalu mulai ciut dan melayang). Isi: brand, pencarian menu (Ctrl/⌘+K), seksi UTAMA & WORKSPACE, grup pohon lipat "Hubungkan website" dan "Model AI" (`[data-nav-group]`, garis pohon + pill + panah `>` pada sub-menu aktif, induknya diberi `data-has-active`; status lipat di `jagain-nav-groups`), footer switch mode malam + profil (titik = status layanan). Badge angka Log forensik = blokir 24 jam dari `/app/stats`; titik merah pada grup Model AI = model AI tidak aktif (heuristik). Menu yang tidak diizinkan untuk peran user tidak dirender. Tint kaca 0.86 di light mode (0.62 di dark) supaya teks putih tetap >= 4.5:1.
- Intro (`#intro`, `initIntro` di `app.js`): sekali per sesi (`sessionStorage` `jagain-intro-seen`), dilewati jika `prefers-reduced-motion`, bisa dilewati dengan klik/Esc/Enter. Putar ulang: buka `/dashboard?intro=1` atau panggil `jagainReplayIntro()` di console. Angka statistik dihitung naik setelah lingkaran mulai terbuka. Elemen yang mengubah tata letak dirender sebelum intro selesai supaya tidak ada konten melompat.
- Font Fira Sans (UI) & Fira Code (payload/kode) via `@fontsource`, ukuran teks minimal 13px (kecuali teks intro 12px, label seksi sidebar 11px).
- Tanpa emoji, titik berdenyut, badge dekoratif, atau angka palsu. Glow/gradien/kaca hanya pada intro, latar halaman, dan sidebar. Setiap angka harus berasal dari database atau `models/metrics.json`.
- Komponen dasar ada di `resources/css/app.css` (`.card`, `.card-lift`, `.btn-*`, `.input`, `.badge-*`, `.data-table`, `.segmented`, `.sb-*`, `.account-popover`).
- Semua teks dari server/payload masuk DOM lewat `textContent` atau `esc()` (payload = input penyerang).

## 6. Menjalankan

```powershell
composer install; npm install
php artisan migrate --seed            # pertama kali; seeder membuat 2 akun demo (password123)
npm run build                         # atau `npm run dev` saat mengembangkan
python -m uvicorn backend.main:app --host 127.0.0.1 --port 5000
php artisan serve --port 8000
php artisan schedule:work             # cek kondisi website tiap menit
php artisan test                      # 94 test (dataset & folder training memakai storage/framework/testing)
python backend/evaluate.py            # hitung ulang models/metrics.json
```

## 7. Checklist publish

1. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-anda`, isi `WAF_API_KEY` (acak, 64 hex).
2. Ganti/hapus akun demo seeder (password `password123`), atau jangan jalankan `--seed` di produksi.
3. `npm run build`, `php artisan config:cache route:cache view:cache`.
4. FastAPI hanya bind ke `127.0.0.1` dan dijalankan sebagai service (systemd/NSSM), bukan `--reload`.
5. Sajikan lewat HTTPS (Nginx/Apache) dengan document root `public/`.
