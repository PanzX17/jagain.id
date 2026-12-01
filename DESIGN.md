# DESIGN.md — Dokumentasi Sistem Desain & Spesifikasi Figma jagain.id

Dokumen ini adalah panduan desain lengkap (**Design System & Screen Blueprint**) untuk memindahkan atau membangun ulang antarmuka **jagain.id** di **Figma** dengan presisi 1:1 terhadap kode produksi (`resources/css/app.css` dan `resources/views/`).

---

## 1. Karakter Visual & Filosofi Desain

- **Arah Desain (Visual Language):** *Quiet Security & GRC Platform* (terinspirasi dari *Fathom / Vanta*). Mengutamakan ketenangan visual, kontras tipografi yang tajam, permukaan *Warm Stone* yang hangat di Mode Terang, dan *Carbon Slate* yang tegas di Mode Gelap.
- **Prinsip Anti-Slop:** Tanpa *glassmorphism* berlebihan, tanpa pendaran lampu neon (*glow*), tanpa gradien dekoratif, tanpa emoji di dalam tabel, dan tanpa animasi berdenyut tanpa henti.
- **Liveliness Dials:**
  - `ENERGY: 1 (Calm)` — Fokus pada kejelasan data forensik dan keterbacaan log.
  - `RHYTHM: 2 (Balanced)` — Kombinasi grid metrik 4 kolom, panel asimetris `3:2` (`60% : 40%`) pada halaman inspeksi, dan tabel data lebar penuh.
  - `MOTION: 1 (Subtle)` — Transisi warna dan rotasi chevron akordion `150ms`.

---

## 2. Figma Variables — Palet Warna (Light & Dark Mode)

Saat membuat **Variables** di Figma, buat satu koleksi bernama **`jagain.id Theme`** dengan 2 Mode: **`Light (Warm Stone)`** dan **`Dark (Carbon Slate)`**.

### A. Surface & Neutral Tokens (`slate-*` Remapped)

| Nama Token Figma | CSS Variable / Class | Light Mode (Warm Stone) | Dark Mode (Carbon Slate) | Kegunaan Utama |
| :--- | :--- | :--- | :--- | :--- |
| `surface/canvas` | `--n-50` (`bg-slate-50` / `dark:bg-slate-950`) | `#FAF9F6` | `#111318` | Latar belakang utama halaman (`body`) |
| `surface/sidebar` | `--sidebar` (`.sidebar`) | `#F3F1EC` | `#0C0E12` | Latar belakang sidebar navigasi kiri |
| `surface/card` | `bg-white` / `dark:bg-slate-900` | `#FFFFFF` | `#171A21` | Kartu (`.card`), Account Card, Popover, Modal |
| `surface/subtle` | `--n-100` (`bg-slate-100` / `dark:bg-slate-800`) | `#F3F1EC` | `#262B36` | Header tabel (`th`), Track segmented control |
| `surface/input` | `bg-white` / `dark:bg-slate-950` | `#FFFFFF` | `#111318` | Kotak input form, select, textarea |
| `surface/code` | `.code-block` | `#171614` | `#111318` | Blok kode perintah & respons JSON |
| `nav/active-fill` | `--nav-active` | `#E4E1DA` | `#252A37` | Latar item menu sidebar yang sedang aktif |
| `nav/hover-fill` | `--nav-hover` | `#EAE7E0` | `#1C202B` | Latar item menu sidebar & popover saat di-hover |

### B. Text & Icon Tokens

| Nama Token Figma | CSS Variable / Class | Light Mode | Dark Mode | Kontras WCAG AA |
| :--- | :--- | :--- | :--- | :--- |
| `text/primary` | `--n-900` / `dark:--n-100` | `#171614` | `#EDEFF3` | > 15.0 : 1 (AAA) |
| `text/secondary` | `--n-800` / `--n-700` | `#3F3C37` | `#B9C0CC` | > 9.5 : 1 (AAA) |
| `text/muted` | `--n-600` / `dark:--n-400` | `#6B665E` | `#949CAB` | 5.3 : 1 / 6.4 : 1 (AA) |
| `text/on-primary` | `text-white` | `#FFFFFF` | `#FFFFFF` | Teks di atas tombol biru primer |
| `text/code` | `.code-block` text | `#F3F1EC` | `#EDEFF3` | Teks di dalam blok kode gelap |

### C. Border & Divider Tokens

| Nama Token Figma | CSS Variable / Class | Light Mode | Dark Mode | Kegunaan Utama |
| :--- | :--- | :--- | :--- | :--- |
| `border/default` | `--n-200` / `dark:--n-800` | `#E5E2DC` | `#262B36` | Garis tepi kartu (`.card`), sidebar, header tabel |
| `border/subtle` | `--n-100` / `dark:--n-800/80` | `#F3F1EC` | `#1F242D` | Garis pemisah antar-baris tabel (`td`) |
| `border/control` | `--n-300` / `dark:--n-700` | `#D3CFC7` | `#353B48` | Garis tepi input form, chip, & tombol sekunder |
| `border/focus` | `outline-blue-700` / `dark:outline-blue-400` | `#1D4ED8` | `#60A5FA` | Cincin fokus keyboard (`2px`, offset `2px`) |

### D. Brand & Semantic Status Tokens

| Status / Peran | Elemen | Light Mode (Fill / Border / Text) | Dark Mode (Fill / Border / Text) |
| :--- | :--- | :--- | :--- |
| **Primary Brand** | `.btn-primary`, Step Circle | Fill: `#1D4ED8` (Hover `#1E40AF`), Text: `#FFFFFF` | Fill: `#2563EB` (Hover `#3B82F6`), Text: `#FFFFFF` |
| **Blocked / Danger** | `.badge-blocked`, Alert Error, Verdict Diblokir | Fill: `#FEF2F2`, Border: `#FECACA`, Text: `#991B1B`, Accent: `#B91C1C` | Fill: `#450A0A` (80%), Border: `#991B1B`, Text: `#FECACA`, Accent: `#F87171` |
| **Allowed / Safe** | `.badge-allowed`, Alert Sukses, Verdict Diizinkan | Fill: `#ECFDF5`, Border: `#A7F3D0`, Text: `#065F46`, Accent: `#047857` | Fill: `#022C22` (80%), Border: `#065F46`, Text: `#A7F3D0`, Accent: `#34D399` |
| **Warning / Heuristic** | `.badge-warn`, Alert Lokal / Retrain Notice | Fill: `#FFFBEB`, Border: `#FDE68A`, Text: `#92400E` | Fill: `#451A03` (80%), Border: `#92400E`, Text: `#FDE68A` |
| **Info / HTTP Method** | `.badge-info` | Fill: `#EFF6FF`, Border: `#BFDBFE`, Text: `#1E40AF` | Fill: `#172554` (80%), Border: `#1E40AF`, Text: `#BFDBFE` |
| **Neutral / Role** | `.badge-neutral` | Fill: `#F3F1EC`, Border: `#E5E2DC`, Text: `#4A4640` | Fill: `#262B36`, Border: `#353B48`, Text: `#D9DDE5` |

---

## 3. Figma Text Styles (Tipografi)

Unduh dan gunakan dua keluarga font berikut di Figma:
1. **Fira Sans** (UI Utama — Regular `400`, Medium `500`, SemiBold `600`)
2. **Fira Code** (Monospace / Payload / IP / Endpoint / JSON — Regular `400`, Medium `500`, **Ligatures: OFF**)

| Nama Text Style Figma | Font Family | Weight | Size | Line Height | Letter Spacing | Pengaturan Tambahan |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `Display / Stat Value` | Fira Sans | SemiBold (`600`) | `30px` | `36px` (`120%`) | `-0.01em` | `tabular-nums` (Angka sejajar) |
| `Heading / Page Title (H2)` | Fira Sans | SemiBold (`600`) | `20px` | `28px` (`140%`) | `-0.01em` | Judul utama setiap halaman |
| `Heading / Card Title (H3)` | Fira Sans | SemiBold (`600`) | `16px` | `24px` (`150%`) | `0` | Judul di dalam `.card-header` |
| `Body / Base` | Fira Sans | Regular (`400`) | `15px` | `22.5px` (`150%`) | `0` | Teks dasar `body` |
| `UI / Control & Table` | Fira Sans | Regular (`400`) | `14px` | `20px` (`143%`) | `0` | Isi tabel, deskripsi, input |
| `UI / Control Medium` | Fira Sans | Medium (`500`) | `14px` | `20px` (`143%`) | `0` | Tombol (`.btn`), Label Form (`.field-label`), Nav Link |
| `Sidebar / Group Header` | Fira Sans | SemiBold (`600`) | `11px` | `16px` (`145%`) | `+0.08em` | `UPPERCASE` (`MONITORING`, `COMPLIANCE`, dll.) |
| `Mono / Payload & Code` | Fira Code | Regular (`400`) | `13px` | `20px` (`154%`) | `0` | IP, URL, Payload, Code Block, Badge (`13px`) |

---

## 4. Layout Grid, Spacing, & Radius di Figma

### A. Ukuran Frame Utama (Artboards)
- **Desktop Frame:** `1440 × 900 px` (Auto-Layout Horizontal: `Sidebar 256px` + `Main Viewport 1184px`).
- **Kontainer Konten (`main`):** Maksimal lebar `1280px` (`max-w-7xl`), rata tengah di dalam Main Viewport, dengan padding `40px` kiri-kanan dan `40px` atas-bawah (`px-10 py-10`).
- **Mobile Frame:** `390 × 844 px` (Top Bar `Height: 56px / h-14` + Konten `Padding: 16px kiri-kanan, 24px atas-bawah`, Sidebar menjadi *Slide-Over Drawer* `256px`).

### B. Skala Radius Sudut (Corner Radius)
- `12px` (`rounded-xl`): `.card`, `.account-card`, `.account-popover`
- `8px` (`rounded-lg`): `.nav-top`, `.nav-group-btn`, `.nav-sublink`, `.segmented`, Alert Banner, Toast
- `6px` (`rounded-md`): `.btn`, `.input`, `.chip`, `.code-block`, tombol di dalam `.segmented`
- `4px` (`rounded`): `.badge`
- `9999px` (`rounded-full`): Titik indikator kesehatan layanan (`8px × 8px`) & lingkaran nomor langkah (`32px × 32px`)

---

## 5. Anatomi Komponen Figma (Component Library)

### 1. Sidebar Gaya Fathom (`Width: 256px`)
Ini adalah komponen identitas utama aplikasi. Gunakan **Aturan Garis Vertikal 38px** saat menyusun Auto-Layout di Figma:
- **Padding Kontainer Navigasi:** `12px` kiri & kanan (`px-3`).
- **Account Switcher Card (`.account-card`):**
  - Posisi: Di bagian paling atas sidebar (`Padding luar: 12px`).
  - Auto-Layout Horizontal: `Padding: 10px kiri-kanan, 8px atas-bawah`, `Gap: 10px`, `Radius: 12px`, `Fill: Card Surface`, `Stroke: 1px Border Default`, `Shadow: 0 1px 2px rgba(0,0,0,0.04)`.
  - Isi:
    1. Kotak Logo: `32 × 32 px`, `Radius: 8px`, Fill `#171614` (Light) / `#EDEFF3` (Dark), Ikon Lucide `shield` `16px`.
    2. Teks Stack: Baris 1 `jagain.id` (`14px SemiBold`), Baris 2 Nama User `Irfan Iswandi` (`13px Muted`).
    3. Status Dot: Lingkaran `8 × 8 px` (`#059669` hijau saat Model AI aktif).
    4. Chevron: Ikon `chevron-down` `16px`.
- **Aturan Penjajaran Teks Navigasi (`X = 38px` dari tepi dalam nav):**
  - **Item Atas (`Dashboard` - `.nav-top`):** `Padding Kiri: 12px` + `Ikon: 16px` + `Gap: 10px` = **Teks mulai di `38px`**.
  - **Header Grup (`MONITORING ▾` - `.nav-group-btn`):** `Padding Kiri: 12px` + `Ikon: 16px` + `Gap: 10px` = **Teks mulai di `38px`**, ditambah `chevron-down` `14px` rata kanan (`ml-auto`).
  - **Sub-Menu (`Inspeksi trafik`, `Log forensik`, dll. - `.nav-sublink`):** **Tanpa ikon**, `Padding Kiri: 38px (2.375rem)`. Hasilnya: huruf pertama sub-menu jatuh **tepat satu garis lurus vertikal** dengan huruf pertama judul grup dan menu `Dashboard`!

### 2. Kartu Konten (`.card`)
- Auto-Layout Vertikal, `Fill: surface/card`, `Stroke: 1px border/default`, `Radius: 12px`, `Clip Content: ON`.
- **Card Header (`.card-header`):** Auto-Layout Horizontal (`Space Between`), `Padding: 20px kiri-kanan, 16px atas-bawah`, `Border-Bottom: 1px border/default`.
- **Card Body (`.card-body`):** `Padding: 20px` di semua sisi.

### 3. Kontrol Tombol & Input
- **Button Default (`.btn`):** `Min-Height: 40px`, `Padding: 0 16px`, `Gap: 8px`, `Radius: 6px`, Ikon Lucide `16 × 16 px`.
- **Button Small (`.btn-sm`):** `Min-Height: 36px`, `Padding: 0 12px`, `Font: 14px Medium`.
- **Input Field (`.input`):** `Min-Height: 40px`, `Padding: 8px 12px`, `Radius: 6px`, `Stroke: 1px border/control`, `Fill: surface/input`.
- **Segmented Tab (`.segmented`):** Kontainer `Padding: 4px`, `Radius: 8px`, `Fill: surface/subtle`, `Stroke: 1px border/default`. Tombol aktif memiliki `Fill: surface/card`, `Radius: 6px`, dan bayangan halus.

---

## 6. Struktur 7 Layar Utama untuk Dibuat di Figma

Buat **7 Frame Desktop (`1440 × 900 px`)** di kanvas Figma Anda dengan susunan berikut:

### Layar 1: Halaman Masuk (`/login`)
- Tanpa sidebar. Satu kolom terpusat (`Max-Width: 448px / max-w-md`) di tengah kanvas.
- **Baris Brand Atas:** Ikon perisai biru `40 × 40 px` + judul `jagain.id` & subjudul di kiri; tombol `Mode gelap` di kanan.
- **Kartu Form Masuk (`Padding: 32px`):** Judul `Masuk`, input `Email`, input `Kata sandi` (dengan tombol ikon mata `eye`), checkbox `Ingat saya`, dan tombol penuh `.btn-primary` `Masuk`.
- **Kartu Akun Demo (`Margin-Top: 24px`, `Padding: 20px`):** Grid `2 × 2` berisi 4 tombol kartu akun (`Security Admin`, `SOC Analyst`, `App Developer`, `Compliance Auditor`).

### Layar 2: Dashboard / Ringkasan (`#overview`)
- **Header Halaman:** Judul `Ringkasan trafik` di kiri; timestamp `Diperbarui 11:30:00` + tombol `Muat ulang` di kanan.
- **Baris 1 — 4 Kartu Statistik (`Grid 4 Kolom, Gap 16px`):**
  1. `Permintaan diperiksa` (Angka utama + subteks `X dalam 24 jam terakhir`)
  2. `Diblokir` (Angka merah `#B91C1C` / `#F87171` + subteks 24 jam)
  3. `Diizinkan` (Angka hijau `#047857` / `#34D399` + `Lolos pemeriksaan`)
  4. `Rasio blokir` (Persentase + `Dari seluruh permintaan`)
- **Baris 2 — Grafik & Breakdown (`Grid 3 Kolom, Gap 24px`):**
  - *Kiri (`2 Kolom / 66%`):* Kartu `Aktivitas 7 hari terakhir` berisi Stacked Bar Chart (`Height: 256px`, warna batang merah `#B91C1C` untuk Diblokir & abu-abu `#94A3B8` untuk Diizinkan).
  - *Kanan (`1 Kolom / 33%`):* Kartu `Jenis serangan diblokir` berisi daftar horizontal progress bar (`SQL Injection`, `Cross-Site Scripting (XSS)`, `Path Traversal`).
- **Baris 3 — Tabel Kejadian Terbaru:** Kartu tabel 6 kolom (`Waktu`, `Sumber IP`, `Endpoint`, `Payload`, `Klasifikasi`, `Tindakan` dengan badge `Diblokir` / `Diizinkan`).

### Layar 3: Inspeksi Trafik (`#inspect`)
- **Header Halaman:** Judul `Inspeksi permintaan` di kiri; Segmented Control `Payload | HTTP request` di kanan.
- **Layout 2 Kolom Asimetris (`Grid 5 Kolom, Gap 24px`):**
  - *Kiri (`3 Kolom / 60%`):*
    - **Varian A (Mode Payload):** Textarea monospace 7 baris + deretan 6 tombol `.chip` contoh serangan + tombol `.btn-primary` `Periksa payload` (`Ctrl + Enter`).
    - **Varian B (Mode HTTP Request):** Grid `[128px Method Select + URL Input]`, input `Query string`, textarea `Body`, input `IP klien`, 3 tombol `.chip` skenario, dan tombol `Periksa request`.
  - *Kanan (`2 Kolom / 40%`):* Kartu `Hasil` berisi:
    - Banner Verdict (`Diblokir` merah dengan ikon `shield-x` atau `Diizinkan` hijau dengan ikon `shield-check` + jenis serangan).
    - Grid Metrik `2 × 2`: `Keyakinan model (98,40%)`, `Tingkat risiko (Badge Kritis)`, `Mesin deteksi (TF-IDF + Random Forest)`, `Waktu inferensi (41,3 ms)`.
    - Teks `Rekomendasi` mitigasi & akordion `Respons JSON`.

### Layar 4: Log Forensik (`#logs`)
- **Header Halaman:** Judul `Log forensik` di kiri; tombol `Ekspor CSV` & tombol merah `Hapus semua log` di kanan.
- **Kartu Filter Pencarian:** Grid 3 kolom (`[1fr Input Cari]`, `[224px Select Klasifikasi]`, `[176px Select Tindakan]`).
- **Kartu Tabel Data 8 Kolom:** `ID`, `Waktu`, `Sumber (IP + Nama Website/User)`, `Endpoint (Method + Path)`, `Payload (Monospace bisa diklik untuk expand)`, `Klasifikasi`, `Keyakinan`, `Tindakan`.
- **Footer Tabel:** Teks `Menampilkan 1–25 dari X log` di kiri; tombol `Sebelumnya` & `Berikutnya` di kanan.

### Layar 5: Evaluasi Model & Dataset Pelatihan (`#model` + `#datasets`)
- **Bagian Atas (Evaluasi Model):**
  - 4 Kartu Statistik (`Akurasi`, `Presisi`, `Recall`, `F1-score`).
  - Grid 2 Kolom:
    - *Kiri:* Kartu `Confusion matrix` (Tabel matriks 2×2 berwarna: Hijau untuk True Negative & True Positive, Kuning untuk False Positive, Merah untuk False Negative).
    - *Kanan:* Kartu `Dataset & konfigurasi` (Daftar pasangan Key-Value 7 baris).
- **Bagian Bawah (Dataset Pelatihan — dipisahkan garis border atas):**
  - Kartu `Pelatihan model` dengan tombol `Latih ulang model`, banner peringatan kuning jika dataset berubah, dan akordion `Log pelatihan`.
  - Kartu Tabel `Daftar dataset` (8 kolom: `Dataset`, `Baris valid`, `Normal`, `Serangan`, `Kolom`, `Ukuran`, `Dipakai`, `Aksi`).
  - Grid `3 : 2` di bawahnya: Kartu Form `Tambah dataset` (Upload CSV, Nama, Jenis serangan, Select Kolom Teks & Label) di kiri + Kartu panduan `Format file` di kanan.

### Layar 6: Integrasi API (`#docs`)
- **Kartu Alur Cara Kerja:** Grid 5 kotak langkah horizontal (`1. Pengunjung` ➔ `2. Middleware` ➔ `3. jagain.id` ➔ `4. Keputusan` ➔ `5. Website`).
- **6 Kartu Langkah Vertikal (Numbered Step Cards dengan lingkaran biru `1` s/d `6`):**
  1. `Online-kan jagain.id` (Segmented tab: `Uji coba (tunnel)` vs `Produksi (VPS)`).
  2. `Daftarkan website & buat API key` (Form input `Nama website` + `Domain` + tombol `Buat API key`, kotak hijau tampilan kunci baru, dan tabel daftar website terhubung).
  3. `Simpan URL & kunci di website Anda` (Blok kode `.env` dengan tombol `Salin`).
  4. `Pasang middleware` (Segmented tab: `Laravel` | `PHP / WordPress` | `Node.js Express` | `Python Flask` dengan blok kode & tombol `Salin`).
  5. `Uji koneksi` (Perintah `curl` ping & simulasi serangan).
  6. `Pantau secara realtime`.
- **Kartu Referensi Endpoint:** Tabel 3 endpoint (`GET /api/v1/ping`, `POST /api/v1/inspect-traffic`, `POST /api/v1/scan`) + contoh JSON respons & daftar kode status HTTP (`200`, `401`, `422`, `429`, `503`).

### Layar 7: Pengguna & Akses (`#users`)
- **Kartu 1 — Pengguna Terdaftar:** Tabel 5 kolom (`Nama & Email`, `Select Peran`, `Select Status Aktif/Nonaktif`, `Login terakhir`, tombol `Simpan`).
- **Kartu 2 — Tambah Pengguna:** Form grid 2 kolom (`Nama`, `Email`, `Kata sandi awal`, `Peran`) + tombol `Tambah pengguna`.
- **Kartu 3 — Matriks Hak Akses:** Tabel matriks perbandingan izin (`scan.run`, `logs.view`, `logs.export`, `logs.clear`, `datasets.view`, `datasets.manage`, `model.train`, `api.manage`, `users.view`, `users.manage`) terhadap 4 peran dengan ikon centang hijau (`check`) dan strip abu-abu (`minus`).

---

## 7. Tiga Cara Cepat Memindahkan Desain Ini ke Figma

1. **Opsi 1 — Otomatis 1-Klik dari Browser Lokal (Paling Cepat):**
   - Pastikan server Laravel sedang berjalan di `http://127.0.0.1:8000`.
   - Buka **Figma**, jalankan plugin komunitas gratis **`html.to.design`** (by ‹div›RIOTS), lalu gunakan ekstensi Chrome `html.to.design` untuk meng-capture setiap halaman (`#overview`, `#inspect`, `#logs`, `#model`, `#docs`, `#users`, dan `/login`) dalam **Mode Terang** maupun **Mode Gelap**. Seluruh Auto-Layout, font Fira Sans/Fira Code, dan warna Warm Stone akan langsung berubah menjadi layer Figma yang bisa diedit!
2. **Opsi 2 — Menggunakan Plugin Resmi Figma di Antigravity / Claude Code:**
   - Hubungkan plugin **Figma MCP** dan minta agen membaca file `DESIGN.md` ini untuk menyusun frame dan variabelnya.
3. **Opsi 3 — Manual dengan Figma Variables:**
   - Salin tabel kode Hex pada **Bagian 2** dan ukuran tipografi pada **Bagian 3** di atas ke dalam *Local Variables* dan *Text Styles* di Figma.
