# Hosting gratis sementara di Render

Pengaturan ada di `render.yaml`. Database memakai SQLite di dalam server.

## Langkah

1. Buka https://dashboard.render.com dan masuk dengan **GitHub**.
2. Buka https://dashboard.render.com/blueprint/new, beri Render akses ke repositori `jagain.id`, lalu pilih.
3. Isi `ADMIN_EMAIL` dan `ADMIN_PASSWORD` (minimal 12 karakter).
4. Klik **Apply** / **Deploy Blueprint**, tunggu sampai statusnya **Live**.

## Batasan

- Data (log pemeriksaan, pengguna tambahan, API key website, isi "Kelola beranda") **hilang setiap server restart**, termasuk setelah tidur. Akun admin dibuat ulang otomatis.
- Tidur setelah 15 menit tanpa pengunjung; bangun sekitar 1 menit. Buka situs sebelum demo.
- RAM 512 MB, CPU 0,1: terasa lambat.
- Pelatihan ulang model tidak bisa di server. Latih di laptop, lalu commit `models/`.

Untuk data permanen, ganti variabel `DB_*` ke MySQL luar (misalnya TiDB Cloud Starter) dan isi `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt` serta `APP_KEY` tetap.

Jangan menjalankan `db:seed` di hosting: seeder membuat akun demo dengan `password123`.
