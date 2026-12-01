# TEMPLATE.md — Gaya Visual "Forest Glass"

Template desain yang diambil dari dashboard jagain.id (`resources/css/app.css`, `resources/js/app.js`, `resources/views/dashboard*.blade.php`). Dipakai untuk membuat ulang tampilan yang sama di proyek lain.

Isi:

1. [Prompt siap pakai](#1-prompt-siap-pakai) (salin ke AI)
2. [Karakter desain](#2-karakter-desain)
3. [Palet warna](#3-palet-warna)
4. [Tipografi](#4-tipografi)
5. [Tata letak](#5-tata-letak)
6. [Komponen](#6-komponen)
7. [Sidebar kaca](#7-sidebar-kaca)
8. [Animasi & gerak](#8-animasi--gerak)
9. [Grafik](#9-grafik)
10. [Aturan yang tidak boleh dilanggar](#10-aturan-yang-tidak-boleh-dilanggar)
11. [Starter CSS](#11-starter-css)

---

## 1. Prompt siap pakai

Salin blok di bawah ke Claude, ChatGPT, v0, Lovable, atau AI lain. Ganti bagian `[...]`.

```text
Buatkan [jenis aplikasi, mis. dashboard admin / aplikasi inventaris] bernama [NAMA]
dengan gaya visual "Forest Glass". Ikuti spesifikasi ini dengan tepat:

KARAKTER
- Tenang, profesional, terasa premium tapi tidak ramai. Data jadi fokus utama.
- Efek kaca, glow, dan gradien HANYA di 3 tempat: latar halaman, sidebar, dan intro screen.
  Kartu, tabel, dan form tetap solid dan bersih.
- Tanpa emoji, tanpa titik berdenyut, tanpa badge dekoratif, tanpa angka palsu.

PALET (light mode)
- Brand hijau tua #0b2f2a, hijau sekunder #14594d, mint #a8f0dc.
- Aksen oranye-merah #e8553a, hanya untuk badge angka / titik peringatan di sidebar.
- Latar halaman: linear-gradient(135deg, #e9f6ef 0%, #f3f1ea 50%, #f8e9de 100%), fixed.
- Netral kehijauan: 50 #F3F8F5, 100 #EAF1ED, 200 #DBE5E0, 300 #C2D0C9, 400 #91A39B,
  500 #6A7B74, 600 #52625B (teks redup), 700 #3C4A44, 800 #2B3732, 900 #12221E (teks utama).
- Tombol primer: #14594d, hover #0b2f2a. Merah/hijau/amber hanya untuk status.
PALET (dark mode)
- Latar: linear-gradient(135deg, #0a201c 0%, #08130f 55%, #16100c 100%).
- Kartu #10221E, border #20322D, teks utama #E4EEEA, teks redup #8EA69D.

TIPOGRAFI
- Fira Sans (400/500/600) untuk UI, Fira Code untuk kode/payload (ligature dimatikan).
- Body 15px, minimal 13px. Judul halaman 20px semibold, judul kartu 16px semibold,
  angka statistik 30px semibold tabular-nums.

TATA LETAK
- Desktop: sidebar kaca melayang 268px di kiri (bisa diciutkan ke 72px), konten max-w 1280px,
  padding 40px. Mobile (<640px): sidebar jadi rail 72px melayang, dibuka di atas backdrop.
- Halaman: header (judul + deskripsi kiri, kontrol kanan) -> 4 kartu statistik ->
  grid 3 kolom (grafik span 2 + kartu ringkasan 1) -> tabel lebar penuh.
- Halaman form: grid 5 kolom, form span 3 dan panel hasil span 2.

KOMPONEN
- Kartu: putih, radius 20px, border tipis, shadow lembut hijau
  (0 1px 2px rgb(11 47 42/.05), 0 10px 28px -14px rgb(11 47 42/.18)).
  Kartu tampilan (statistik/grafik) naik 5px saat hover; kartu form/tabel diam.
- Tombol & input: tinggi 40px, radius 8px, teks 14px, ring fokus hijau.
- Badge status: radius 4px, latar pucat + teks tua + border (merah/hijau/amber/netral).
- Tabel: header latar netral-50, baris dipisah garis netral-100.
- Segmented control untuk tab, chip untuk contoh input.

SIDEBAR KACA
- Radius 24px, inset 12px dari tepi layar, tinggi penuh, sticky.
- Latar rgb(11 47 42 / .86) (dark: .62) + backdrop-filter blur(22px) saturate(150%),
  border putih 25%, inset highlight putih 28% di tepi atas.
- Glow hangat di 38% bawah: gradien transparan -> rgb(232 140 80 / .45).
- Isi: logo bulat (latar #14594d, ikon mint) + nama, kotak pencarian menu (Ctrl+K),
  label seksi 11px uppercase letter-spacing .12em, item menu 44px radius 14px.
- Item aktif: gradien putih 22% -> 7%, border putih 35%, inset highlight.
- Footer: switch mode malam + profil (avatar mint dengan titik status).
- Tombol ciut bulat putih 28px menempel di tepi kanan, chevron berputar 180 derajat.

ANIMASI
- Intro sekali per sesi: latar radial hijau gelap, logo muncul (scale .8 -> 1, glow mint),
  teks kecil, progress bar mint 120px, 14 partikel mint melayang naik. Durasi ~2,9 detik,
  bisa dilewati dengan klik/Esc/Enter.
- Transisi ke dashboard: clip-path lingkaran membesar dari pojok kiri atas, 1,3 detik,
  cubic-bezier(.65,0,.35,1). Angka statistik dihitung naik (ease-out cubic, 1 detik).
- Mikro: hover warna 150ms, lebar sidebar 350ms cubic-bezier(.4,0,.2,1),
  card lift 250ms cubic-bezier(.22,.8,.24,1).
- Hormati prefers-reduced-motion: matikan intro dan semua animasi.

AKSESIBILITAS
- Kontras teks minimal 4.5:1 (termasuk teks putih di atas sidebar kaca).
- Target sentuh minimal 40-44px, fokus terlihat jelas, ikon pakai Lucide (stroke 1.75).

Stack: [mis. Laravel Blade + Tailwind v4 / React + Tailwind / HTML biasa].
```

---

## 2. Karakter desain

| Aspek | Nilai |
| :--- | :--- |
| Nama gaya | Forest Glass |
| Suasana | Tenang, hutan teduh, sore hari (hijau tua + glow peach di bawah) |
| Energi | Rendah. Data dan tabel tetap mudah dibaca |
| Kedalaman | Dua lapis: latar gradasi di belakang, kartu solid di depan, sidebar kaca melayang di atas keduanya |
| Bentuk | Sudut membulat besar (kartu 20px, sidebar 24px, item menu 14px) |
| Ikon | Lucide, garis, stroke 1.75, ukuran 16px (tombol) / 20px (sidebar) |

Efek "mewah" (kaca, glow, gradien) dipakai hemat, hanya di tiga tempat: **latar halaman, sidebar, intro**. Kartu, tabel, dan form polos supaya data tetap jadi fokus.

---

## 3. Palet warna

### Brand

| Token | Hex | Dipakai untuk |
| :--- | :--- | :--- |
| `--green` | `#0b2f2a` | Warna dasar sidebar, tooltip, hover tombol primer |
| `--green2` | `#14594d` | Tombol primer, latar logo, switch aktif |
| `--mint` | `#a8f0dc` | Ikon logo, ring fokus di sidebar, avatar, progress bar intro |
| `--accent` | `#e8553a` | Badge angka dan titik peringatan di sidebar (tidak dipakai di tempat lain) |

### Skala brand (`blue-*` dipetakan ke hijau)

| 50 | 100 | 200 | 300 | 400 | 500 | 600 | 700 | 800 | 900 | 950 |
| :-- | :-- | :-- | :-- | :-- | :-- | :-- | :-- | :-- | :-- | :-- |
| `#E7F5F0` | `#CDEBE0` | `#A8F0DC` | `#7FD9BF` | `#8BE3CA` | `#2A9A7C` | `#1B7A63` | `#14594D` | `#0B2F2A` | `#0A2622` | `#061714` |

### Netral kehijauan (`slate-*` dipetakan ke `--n-*`)

| Token | Light | Dark | Peran |
| :--- | :--- | :--- | :--- |
| `--n-50` | `#F3F8F5` | `#F1F7F4` | Latar header tabel (light) |
| `--n-100` | `#EAF1ED` | `#E4EEEA` | Garis baris tabel / **teks utama (dark)** |
| `--n-200` | `#DBE5E0` | `#CCDBD5` | Border kartu, grid grafik (light) |
| `--n-300` | `#C2D0C9` | `#A9BEB6` | Border input |
| `--n-400` | `#91A39B` | `#8EA69D` | Bar "diizinkan" / **teks redup (dark)** |
| `--n-500` | `#6A7B74` | `#687E76` | Placeholder |
| `--n-600` | `#52625B` | `#4A5F57` | **Teks redup (light)**, kontras 6.2:1 |
| `--n-700` | `#3C4A44` | `#2F433D` | Teks sekunder |
| `--n-800` | `#2B3732` | `#20322D` | Border (dark) |
| `--n-900` | `#12221E` | `#10221E` | **Teks utama (light)** / kartu (dark) |
| `--n-950` | `#0A1613` | `#08130F` | Kanvas (dark) |

### Latar & permukaan

| Token | Light | Dark |
| :--- | :--- | :--- |
| `--page-bg` | `linear-gradient(135deg, #e9f6ef 0%, #f3f1ea 50%, #f8e9de 100%)` mint, krem, peach | `linear-gradient(135deg, #0a201c 0%, #08130f 55%, #16100c 100%)` |
| `--card-bg` | `#ffffff` | `#10221E` |
| `--card-shadow` | `0 1px 2px rgb(11 47 42/.05), 0 10px 28px -14px rgb(11 47 42/.18)` | `0 1px 2px rgb(0 0 0/.3), 0 10px 28px -14px rgb(0 0 0/.6)` |
| `--card-shadow-hover` | `0 2px 4px rgb(11 47 42/.06), 0 18px 36px -16px rgb(11 47 42/.26)` | `0 2px 4px rgb(0 0 0/.35), 0 18px 36px -16px rgb(0 0 0/.75)` |
| `--sb-tint` | `rgb(11 47 42 / .86)` | `rgb(11 47 42 / .62)` |

### Warna status (hanya untuk status)

| Status | Badge light (bg / teks / border) | Badge dark |
| :--- | :--- | :--- |
| Bahaya / diblokir | `red-50` / `red-800` / `red-200` | `red-950/80` / `red-200` / `red-800` |
| Aman / diizinkan | `emerald-50` / `emerald-800` / `emerald-200` | `emerald-950/80` / `emerald-200` / `emerald-800` |
| Peringatan | `amber-50` / `amber-800` / `amber-200` | `amber-950/80` / `amber-200` / `amber-800` |
| Info | `blue-50` / `blue-800` / `blue-200` (hijau brand) | `blue-950/80` / `blue-200` / `blue-800` |
| Netral | `slate-100` / `slate-700` / `slate-200` | `slate-800` / `slate-200` / `slate-700` |

---

## 4. Tipografi

| Peran | Font | Ukuran / berat |
| :--- | :--- | :--- |
| UI | **Fira Sans** (400, 500, 600) via `@fontsource/fira-sans` | Body 15px, line-height normal, antialiased |
| Kode, payload | **Fira Code** (400, 500) via `@fontsource/fira-code` | 13px, ligature **dimatikan** (`->` tidak jadi panah) |
| Judul halaman (h2) | Fira Sans | 20px (`text-xl`), semibold, `text-wrap: balance` |
| Judul kartu | Fira Sans | 16px, semibold |
| Angka statistik | Fira Sans | 30px (`text-3xl`), semibold, `tabular-nums` |
| Label / hint / sel tabel | Fira Sans | 14px (`text-sm`) |
| Badge, kbd | Fira Sans | 13px / 12px |
| Label seksi sidebar | Fira Sans | 11px, 600, uppercase, letter-spacing `.12em` |

Ukuran minimum 13px. Pengecualian: teks intro 12px dan label seksi sidebar 11px.

---

## 5. Tata letak

### Shell aplikasi

```text
┌──────────────────────────────────────────────────────────────────────┐
│ ┌──────────────┐                                                     │  latar: gradasi
│ │ (logo) Nama  │o  ← tombol ciut   ┌──────── max-w 1280px ────────┐  │  mint → krem → peach
│ │ [Cari  Ctrl K]│                   │ Judul halaman        [kontrol]│  │
│ │ UTAMA        │                   │ deskripsi singkat              │  │
│ │ ▣ Dashboard  │                   │                                │  │
│ │ ▣ Inspeksi   │                   │ [stat] [stat] [stat] [stat]    │  │
│ │ ▣ Log     12 │                   │                                │  │
│ │ WORKSPACE    │                   │ [ grafik (2/3)  ][ ringkas 1/3]│  │
│ │ ▣ Model    • │                   │                                │  │
│ │ ▸ Website    │                   │ [ tabel lebar penuh           ]│  │
│ │ ░░ glow ░░░░ │                   └────────────────────────────────┘  │
│ │ Mode malam ○ │                                                     │
│ │ (AB) Nama    │                                                     │
│ └──────────────┘                                                     │
└──────────────────────────────────────────────────────────────────────┘
```

| Bagian | Ukuran |
| :--- | :--- |
| Sidebar | 268px (terbuka) / 72px (ciut), padding luar 12px, tinggi `100dvh`, sticky |
| Konten | `max-w-7xl` (1280px), tengah. Padding `px-4 py-6` mobile, `px-10 py-10` di `lg` |
| Header halaman | `flex justify-between items-end flex-wrap gap-3`, margin bawah 24px |
| Jarak antar kartu | 16px (baris statistik), 24px (antar seksi) |

### Pola grid

| Pola | Kelas Tailwind | Dipakai di |
| :--- | :--- | :--- |
| 4 kartu statistik | `grid gap-4 sm:grid-cols-2 xl:grid-cols-4` | Ringkasan |
| Grafik + ringkasan | `grid gap-6 xl:grid-cols-3`, grafik `xl:col-span-2` | Ringkasan |
| Form + hasil | `grid gap-6 xl:grid-cols-5`, form `xl:col-span-3`, hasil `xl:col-span-2` | Inspeksi |
| Tabel penuh | `.card` > `overflow-x-auto` > `.data-table` | Log, pengguna |
| Halaman login | Kartu tunggal `max-w-md` di tengah layar, padding 24/32px | Login |

### Responsif

| Lebar | Perilaku |
| :--- | :--- |
| `< 640px` | Sidebar selalu mulai ciut, melayang (`position: fixed`) sebagai rail 72px. Saat dibuka muncul backdrop `rgb(3 9 8/.45)`. Konten diberi `padding-left: 100px` |
| `>= 640px` | Sidebar sticky di samping konten; status ciut disimpan di `localStorage` |
| `>= 1280px (xl)` | Grid 4 kolom statistik, 3 dan 5 kolom aktif |

Status ciut ditentukan oleh skrip kecil di `<head>` sebelum halaman pertama kali digambar, supaya tata letak tidak melompat.

---

## 6. Komponen

| Komponen | Spesifikasi |
| :--- | :--- |
| `.card` | Latar `--card-bg`, border `slate-200/70` (dark `slate-800`), radius 20px, `--card-shadow` |
| `.card-lift` | Hover: `translateY(-5px)` + `--card-shadow-hover`, 250ms `cubic-bezier(.22,.8,.24,1)`. **Hanya** kartu tampilan (statistik, grafik), tidak untuk kartu form/tabel |
| `.card-header` | `flex justify-between`, `px-5 py-4`, garis bawah |
| `.card-body` | padding 20px |
| `.btn` | Tinggi min 40px, `px-4`, radius 8px, 14px medium, ikon 16px, transisi warna 150ms. Disabled: opacity 60% |
| `.btn-primary` | `#14594d` → hover `#0b2f2a` (dark: `#1B7A63` → `#2A9A7C`) |
| `.btn-secondary` | Putih, border `slate-300`, hover `slate-100` |
| `.btn-danger` | Putih, border `red-300`, teks `red-700` |
| `.btn-ghost` | Transparan, hover `slate-100` |
| `.btn-sm` | Tinggi 36px, `px-3` |
| `.input` | Tinggi 40px, radius 8px, border `slate-300`, fokus: border `blue-700` + ring 2px `blue-700/20` |
| `.input-mono` | Fira Code 13px (untuk payload/kode) |
| `.field-label` / `.field-hint` / `.field-error` | 14px medium / 14px redup / 14px merah |
| `.badge-*` | `px-2 py-0.5`, radius 4px, 13px medium, latar pucat + teks tua + border |
| `.data-table` | 14px; `th` latar `slate-50`, teks redup medium; `td` `px-4 py-3`, garis `slate-100` |
| `.segmented` | Track `slate-100` dengan padding 4px; tombol aktif putih + `shadow-sm` |
| `.chip` | Tinggi 36px, radius 8px, border, hover `slate-100` |
| `.code-block` | Latar `slate-900`, teks `slate-100`, Fira Code 13px, radius 8px, padding 16px |
| `.account-popover` | Muncul di atas profil sidebar, radius 12px, `shadow-lg`, min 232px |
| Toast | Bawah tengah, `slate-900` (dark: `slate-100`), radius 8px |
| Progress bar | Track `h-2 rounded-full slate-100`, isi `red-700` (atau warna status) |
| Fokus | `outline 2px offset 2px blue-700` (di sidebar: mint) |

---

## 7. Sidebar kaca

Bagian yang paling khas dari gaya ini.

| Elemen | Spesifikasi |
| :--- | :--- |
| Kontainer `.sb` | Radius 24px; latar `--sb-tint`; `backdrop-filter: blur(22px) saturate(150%)`; border `1px rgb(255 255 255/.25)`; shadow `inset 0 1px 0 rgb(255 255 255/.28), 0 18px 40px -18px rgb(11 47 42/.45), 0 2px 6px rgb(11 47 42/.12)`; teks putih |
| Glow bawah `::before` | Tinggi 38% dari bawah, `linear-gradient(to bottom, transparent, rgb(232 140 80/.45))`, di belakang isi |
| Logo | Lingkaran 40px, latar `#14594d`, ikon mint 22px, ring inset mint 35% |
| Pencarian | Tinggi 40px, radius 12px, latar putih 8%, border putih 18%; fokus: border + ring mint; `kbd` "Ctrl K" |
| Label seksi | 11px, uppercase, `.12em`, putih 66%. Saat ciut berubah jadi garis 1px putih 22% |
| Item menu | Tinggi 44px, radius 14px, 14px medium, putih 92%, ikon 20px. Hover: putih 8% |
| Item aktif | `linear-gradient(180deg, rgb(255 255 255/.22), rgb(255 255 255/.07))`, border putih 35%, `inset 0 1px 0 rgb(255 255 255/.4)` |
| Badge angka | Pil, latar `--accent`, teks `#2a0b04`, 12px semibold, tabular |
| Titik peringatan | 8px, `--accent`, ring 2px hijau. Saat ciut pindah ke pojok ikon |
| Sub-menu lipat | Chevron berputar `-90deg` saat tertutup; sub-item 36px, indent 48px, titik warna 8px |
| Footer | Garis atas putih 14%; switch 36x20px (aktif: track `#14594d` + border mint, knob mint); profil 52px dengan avatar mint 36px + titik status 11px |
| Tombol ciut | Lingkaran putih 28px di `top: 30px; right: -14px`, ikon chevron hijau, area klik 44px |
| Tooltip (saat ciut) | `position: fixed`, latar `--green`, teks putih 13px, radius 8px |

Tint 0.86 di light mode (lebih pekat dari 0.62) supaya teks putih tetap di atas kontras 4.5:1 walaupun latar di belakangnya terang.

---

## 8. Animasi & gerak

### Intro (sekali per sesi)

| Waktu | Kejadian |
| :--- | :--- |
| 0 s | Layar penuh `radial-gradient(circle, #0f4a42 0%, #0a2e29 30%, #05120f 62%, #030908 100%)`. 14 partikel mint 3px mulai melayang |
| 0,2 s | Logo putih 54px: `opacity 0→1`, `scale .8→1`, 0,9 s `cubic-bezier(.22,.8,.24,1)`, `drop-shadow(0 0 14px rgb(168 240 220/.55))` |
| 0,8 s | Teks "Menyiapkan …" 12px muncul (fade 0,5 s) |
| 0,9 s | Progress bar 120x2px: isi mint `scaleX 0→1`, 1,3 s `cubic-bezier(.4,0,.2,1)` |
| 2,5 s | Isi intro fade out (0,4 s) |
| 2,9 s | Dashboard terbuka: `clip-path: circle(0 at 0 0) → circle(150vmax at 0 0)`, 1,3 s `cubic-bezier(.65,0,.35,1)` |
| +0,15 s | Angka statistik dihitung naik dari 0 |

Partikel: posisi acak (`left 10–90%`, `top 35–90%`), durasi 2,6–4,6 s, delay 0–1,6 s, loop: `opacity 0 → .75 (20%) → 0`, `translateY(0 → -90px)`.

Aturan intro:
- Disimpan di `sessionStorage`, jadi hanya muncul sekali per tab.
- Bisa dilewati dengan klik, Esc, Enter, atau Spasi.
- Tidak tampil sama sekali jika `prefers-reduced-motion: reduce`.
- Dashboard di belakangnya sudah dirender (`inert`) sehingga tidak ada konten melompat saat terbuka.

### Count-up angka

```js
function countUp(el, to, format, duration = 1000) {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches || !to) { el.textContent = format(to); return; }
  const start = performance.now();
  const step = now => {
    const t = Math.min(1, (now - start) / duration);
    el.textContent = format(to * (1 - Math.pow(1 - t, 3))); // ease-out cubic
    if (t < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}
```

### Gerak mikro

| Elemen | Durasi | Easing |
| :--- | :--- | :--- |
| Hover warna (tombol, item, chip) | 150ms | default |
| Card lift | 250ms | `cubic-bezier(.22,.8,.24,1)` |
| Lebar sidebar, rotasi chevron ciut | 350ms | `cubic-bezier(.4,0,.2,1)` |
| Switch mode malam (knob geser 16px) | 200ms | `cubic-bezier(.4,0,.2,1)` |
| Chevron sub-menu | 150ms | default |
| Animasi grafik | 250ms | default Chart.js |

Semua animasi dimatikan lewat:

```css
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after { transition-duration: 0ms !important; animation-duration: 0ms !important; }
}
```

---

## 9. Grafik

Chart.js, bar bertumpuk, font Fira Sans 13px, legend di bawah (kotak 12px), tanpa grid sumbu X.

| Token | Light | Dark |
| :--- | :--- | :--- |
| Seri bahaya | `#b91c1c` | `#ef4444` |
| Seri aman / netral | `#91A39B` | `#4A5F57` |
| Teks legend | `#2B3732` | `#CCDBD5` |
| Tick | `#52625B` | `#8EA69D` |
| Grid Y | `#DBE5E0` | `#20322D` |

Bar: `borderRadius: 3`, `maxBarThickness: 36`. Saat tema berganti, warna diperbarui dengan `chart.update('none')` (tanpa animasi).

---

## 10. Aturan yang tidak boleh dilanggar

1. Kaca, glow, dan gradien hanya di latar halaman, sidebar, dan intro.
2. Aksen `#e8553a` hanya untuk badge/titik peringatan di sidebar.
3. Merah, hijau, amber hanya untuk status, tidak untuk dekorasi.
4. Tanpa emoji, titik berdenyut, badge dekoratif, atau angka palsu. Setiap angka berasal dari data nyata.
5. `.card-lift` tidak dipakai di kartu yang berisi form atau tabel (target klik tidak boleh bergeser).
6. Ukuran teks minimal 13px; kontras teks minimal 4.5:1 di kedua mode.
7. Target sentuh minimal 40px (item sidebar 44px).
8. Semua animasi harus menghormati `prefers-reduced-motion`.
9. Teks dari server/input pengguna masuk ke DOM lewat `textContent` atau di-escape.

---

## 11. Starter CSS

Token minimal untuk proyek baru (Tailwind v4). Komponen lengkap ada di `resources/css/app.css`.

```css
@import 'tailwindcss';
@import '@fontsource/fira-sans/400.css';
@import '@fontsource/fira-sans/500.css';
@import '@fontsource/fira-sans/600.css';
@import '@fontsource/fira-code/400.css';

@custom-variant dark (&:where(.dark, .dark *));

@theme {
  --font-sans: 'Fira Sans', ui-sans-serif, system-ui, sans-serif;
  --font-mono: 'Fira Code', ui-monospace, monospace;

  --color-slate-50: var(--n-50);   --color-slate-100: var(--n-100);
  --color-slate-200: var(--n-200); --color-slate-300: var(--n-300);
  --color-slate-400: var(--n-400); --color-slate-500: var(--n-500);
  --color-slate-600: var(--n-600); --color-slate-700: var(--n-700);
  --color-slate-800: var(--n-800); --color-slate-900: var(--n-900);
  --color-slate-950: var(--n-950);

  --color-blue-50: #E7F5F0;  --color-blue-100: #CDEBE0; --color-blue-200: #A8F0DC;
  --color-blue-300: #7FD9BF; --color-blue-400: #8BE3CA; --color-blue-500: #2A9A7C;
  --color-blue-600: #1B7A63; --color-blue-700: #14594D; --color-blue-800: #0B2F2A;
  --color-blue-900: #0A2622; --color-blue-950: #061714;
}

:root {
  --green: #0b2f2a; --green2: #14594d; --mint: #a8f0dc; --accent: #e8553a;
  --n-50: #F3F8F5; --n-100: #EAF1ED; --n-200: #DBE5E0; --n-300: #C2D0C9; --n-400: #91A39B;
  --n-500: #6A7B74; --n-600: #52625B; --n-700: #3C4A44; --n-800: #2B3732; --n-900: #12221E; --n-950: #0A1613;
  --page-bg: linear-gradient(135deg, #e9f6ef 0%, #f3f1ea 50%, #f8e9de 100%);
  --card-bg: #fff;
  --card-shadow: 0 1px 2px rgb(11 47 42 / .05), 0 10px 28px -14px rgb(11 47 42 / .18);
  --card-shadow-hover: 0 2px 4px rgb(11 47 42 / .06), 0 18px 36px -16px rgb(11 47 42 / .26);
  --sb-tint: rgb(11 47 42 / .86);
}
.dark {
  --n-50: #F1F7F4; --n-100: #E4EEEA; --n-200: #CCDBD5; --n-300: #A9BEB6; --n-400: #8EA69D;
  --n-500: #687E76; --n-600: #4A5F57; --n-700: #2F433D; --n-800: #20322D; --n-900: #10221E; --n-950: #08130F;
  --page-bg: linear-gradient(135deg, #0a201c 0%, #08130f 55%, #16100c 100%);
  --card-bg: #10221E;
  --card-shadow: 0 1px 2px rgb(0 0 0 / .3), 0 10px 28px -14px rgb(0 0 0 / .6);
  --card-shadow-hover: 0 2px 4px rgb(0 0 0 / .35), 0 18px 36px -16px rgb(0 0 0 / .75);
  --sb-tint: rgb(11 47 42 / .62);
}

body {
  @apply text-slate-900 dark:text-slate-100 font-sans text-[15px] antialiased;
  background: var(--page-bg) fixed;
  background-color: var(--n-50);
}

.card { @apply border border-slate-200/70 dark:border-slate-800 rounded-[20px]; background: var(--card-bg); box-shadow: var(--card-shadow); }
.card-lift { transition: transform .25s cubic-bezier(.22,.8,.24,1), box-shadow .25s ease; }
.card-lift:hover { transform: translateY(-5px); box-shadow: var(--card-shadow-hover); }

.sb {
  border-radius: 24px; color: #fff; position: relative; isolation: isolate;
  background: var(--sb-tint);
  border: 1px solid rgb(255 255 255 / .25);
  backdrop-filter: blur(22px) saturate(150%);
  box-shadow: inset 0 1px 0 rgb(255 255 255 / .28), 0 18px 40px -18px rgb(11 47 42 / .45), 0 2px 6px rgb(11 47 42 / .12);
}
.sb::before {
  content: ''; position: absolute; inset: auto 0 0 0; height: 38%; z-index: -1;
  border-radius: 0 0 23px 23px; pointer-events: none;
  background: linear-gradient(to bottom, transparent, rgb(232 140 80 / .45));
}
```
